import { useQuery } from "@tanstack/react-query";
import { router, type Href } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { fromMinor, minorOf, sumMinor } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { NetWorth, NetWorthItem, NetWorthPosition } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Line, LinkButton, LinkRow, Loaded, Notice, Segments, Sheet, Tag, Text } from "@/ui";
import { Columns, Legend } from "@/ui/Columns";
import { Page } from "@/ui/Page";
import { isoDate } from "@/utils/format";

const RANGES = ["6", "12", "24"] as const;
const REASONS = ["savings", "installments", "valuation", "market", "fx", "scope"] as const;

type Point = NetWorth["points"][number];

/** Varlıklar eksi borçlar. Toplamı, geçmişi ve değişimin nedenlerini sunucu hesaplar. */
export default function NetWorthScreen() {
    const t = useTranslations("networth");
    const [months, setMonths] = useState<(typeof RANGES)[number]>("12");
    const page = useQuery({
        queryKey: ["ledger", "net-worth", months],
        queryFn: async ({ signal }) => {
            const [worth, items] = await Promise.all([getData<NetWorth>("/net-worth", { months }, signal), getData<NetWorthItem[]>("/net-worth/items", undefined, signal)]);
            return { worth, closed: items.filter((i) => i.closed_on !== null) };
        },
    });

    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Button label={t("form.title")} onPress={() => router.push("/varlik-duzenle")} />
            <Loaded query={page}>
                {({ worth }) => (
                    <>
                        {worth.missing_currencies.length > 0 ? (
                            <Notice tone="accent">{t("missing", { currencies: worth.missing_currencies.join(", ") })}</Notice>
                        ) : (
                            worth.stale && <Notice tone="accent">{t("stale")}</Notice>
                        )}
                        <Total worth={worth} />
                    </>
                )}
            </Loaded>
            <Segments label={t("range.label")} value={months} onChange={setMonths} options={RANGES.map((count) => ({ value: count, label: t("range.months", { count }) }))} />
            {page.data && (
                <>
                    <History worth={page.data.worth} />
                    <Changes worth={page.data.worth} />
                    <Positions worth={page.data.worth} side="assets" />
                    <Positions worth={page.data.worth} side="debts" />
                    <Closed items={page.data.closed} />
                    <Sheet title={t("method.title")}>
                        <View style={{ padding: 16, gap: 10 }}>
                            {(["history", "installments", "loans", "rates"] as const).map((note) => <Text key={note} size="small" tone="ink2">{t(`method.${note}`)}</Text>)}
                        </View>
                    </Sheet>
                </>
            )}
        </Page>
    );
}

const changeOf = (point?: Point) => (point?.change ? sumMinor(REASONS.map((r) => point.change?.[r])) : null);

function Total({ worth }: { worth: NetWorth }) {
    const t = useTranslations("networth.result");
    const colors = useColors();
    const { money } = useFormat();
    const amount = (value: string) => money(value, worth.currency);
    const negative = minorOf(worth.net) < 0;
    const month = changeOf(worth.points.at(-1));

    return (
        <View style={{ gap: 12 }}>
            <View style={{ gap: 4 }}>
                <Text size="small" tone="ink2" font="strong">{t("net")}</Text>
                <Text size="hero" font="serif" tone={negative ? "danger" : "ink"} adjustsFontSizeToFit numberOfLines={1} style={{ fontVariant: ["lining-nums"] }}>{negative ? "−" : ""}{amount(worth.net)}</Text>
                <Text size="small" tone="ink2">
                    {t("today", { currency: worth.currency })}. {month === null ? t("first") : t(month > 0 ? "up" : month < 0 ? "down" : "same", { amount: money(fromMinor(month), worth.currency) })}
                </Text>
            </View>
            <View style={{ borderTopWidth: 1, borderColor: colors.rule, paddingTop: 8, gap: 6 }}>
                {(["assets", "debts"] as const).map((side) => (
                    <View key={side} style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text tone="ink2">{t(side)}</Text>
                        <Text font="strong">{amount(worth[side])}</Text>
                    </View>
                ))}
            </View>
        </View>
    );
}

/** Ay sonları ve bugün: varlık ve borç sütunları; seçilen ayın net değeri üstte yazar. */
function History({ worth }: { worth: NetWorth }) {
    const t = useTranslations("networth");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { date, money, shortMonth } = useFormat();
    const { hidden } = usePreferences();
    const [picked, setPicked] = useState<string | null>(null);
    const current = worth.points.find((p) => p.date === picked) ?? worth.points.at(-1);
    const signed = (value: string) => `${minorOf(value) < 0 ? "−" : ""}${money(value, worth.currency)}`;
    if (current === undefined) return null;

    return (
        <Sheet title={t("chart.title")}>
            {hidden ? (
                <Text tone="ink2" style={{ padding: 16 }}>{tCharts("hidden")}</Text>
            ) : (
                <>
                    <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 2 }}>
                        <Text font="strong">{date(current.date)}: {signed(current.net)}</Text>
                        <Text size="small" tone="ink2">{t("result.assets")} {signed(current.assets)} · {t("result.debts")} {signed(current.debts)}</Text>
                    </View>
                    <Columns
                        columns={worth.points.map((p) => ({
                            key: p.date,
                            label: shortMonth(p.date),
                            spoken: `${date(p.date)}: ${t("result.net")} ${signed(p.net)}, ${t("result.assets")} ${signed(p.assets)}, ${t("result.debts")} ${signed(p.debts)}`,
                            bars: [{ minor: minorOf(p.assets), color: colors.income }, { minor: minorOf(p.debts), color: colors.ink }],
                        }))}
                        selected={current.date}
                        onSelect={setPicked}
                    />
                    <Legend items={[{ color: colors.income, label: t("result.assets") }, { color: colors.ink, label: t("result.debts") }]} />
                </>
            )}
            {!worth.exact && <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingBottom: 12 }}>{t("approx")}</Text>}
        </Sheet>
    );
}

/** Değişimin nedenleri; bu ay ya da görünen dönem. */
function Changes({ worth }: { worth: NetWorth }) {
    const t = useTranslations("networth");
    const colors = useColors();
    const { money, shortDay } = useFormat();
    const [span, setSpan] = useState<"month" | "period">("month");
    const measured = worth.points.filter((p) => p.change !== null);
    if (measured.length === 0) return null;

    const since = { date: shortDay(worth.points[0].date) };
    const points = span === "month" ? measured.slice(-1) : measured;
    const rows = REASONS.map((reason) => ({ reason, minor: sumMinor(points.map((p) => p.change?.[reason])) })).filter((r) => r.minor !== 0);
    const total = rows.reduce((sum, r) => sum + r.minor, 0);
    const repaid = sumMinor(points.map((p) => p.debt_repaid));
    const signed = (minor: number) => `${minor > 0 ? "+" : minor < 0 ? "−" : ""}${money(fromMinor(minor), worth.currency)}`;

    return (
        <Sheet title={t("changes.title")}>
            {/* Tek ayda "bu ay" ile bütün dönem aynıdır. */}
            {measured.length > 1 && (
                <View style={{ padding: 12 }}>
                    <Segments label={t("changes.title")} value={span} onChange={setSpan} options={[{ value: "month", label: t("changes.month") }, { value: "period", label: `${since.date} – ${shortDay(points[points.length - 1].date)}` }]} />
                </View>
            )}
            {rows.map(({ reason, minor }) => <Line key={reason} label={t(`changes.reasons.${reason}`)}><Text style={{ flexShrink: 0 }}>{signed(minor)}</Text></Line>)}
            <Line label={t("changes.total")} last><Text font="strong">{signed(total)}</Text></Line>
            {repaid > 0 && (
                // Toplamın dışındadır (ADR 0075).
                <View style={{ margin: 12, marginTop: 0, padding: 12, gap: 6, borderRadius: 3, backgroundColor: colors.paper2 }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text size="small" tone="ink2" style={{ flex: 1 }}>{span === "month" ? t("repaid.month") : t("repaid.period", since)}</Text>
                        <Text size="small">{money(fromMinor(repaid), worth.currency)}</Text>
                    </View>
                    <Text size="small" tone="ink3">{t("repaid.note")}</Text>
                </View>
            )}
        </Sheet>
    );
}

function hrefOf({ source, type, ref_id: id }: NetWorthPosition): Href | null {
    // Vadeli hesabın telefonda henüz sayfası yoktur.
    if (source === "deposit") return null;
    if (source === "circle") return "/gunler";
    if (source === "item") return { pathname: "/varlik", params: { id: id ?? "" } };
    if (source === "loan") return { pathname: "/kredi", params: { id: id ?? "" } };
    if (source === "portfolio") return "/portfoy";
    if (source === "people") return "/borclar";
    return source === "installments" || type === "credit_card" ? "/kartlar" : "/hesaplar";
}

function Positions({ worth, side }: { worth: NetWorth; side: "assets" | "debts" }) {
    const t = useTranslations("networth");
    const tType = useTranslations("networth.types");
    const tSymbol = useTranslations("rates.symbols");
    const { date, money } = useFormat();
    const today = isoDate(new Date());
    // Üç aydan eski değer güncellenmeli.
    const staleBefore = shiftMonth(today.slice(0, 7), -3) + today.slice(7);
    const rows = worth.positions.filter((p) => p.is_debt === (side === "debts"));

    const nameOf = (p: NetWorthPosition) => {
        if (p.source === "installments") return t("list.installments", { name: p.name || t("list.installmentsUnnamed") });
        if (p.source === "portfolio") return tSymbol(p.name as Parameters<typeof tSymbol>[0]);
        if (p.source === "people") return t(p.type === "lent" ? "list.people.lent" : "list.people.borrowed");
        return p.name;
    };

    return (
        <Sheet title={t(`result.${side}`)} aside={<Text font="strong">{money(worth[side], worth.currency)}</Text>}>
            {rows.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t(side === "assets" ? "list.noAssets" : "list.noDebts")}</Text>}
            {rows.map((p) => {
                const href = hrefOf(p);
                return <LinkRow
                    key={`${p.source}-${p.type}-${p.ref_id ?? p.name}`}
                    label={nameOf(p)}
                    detail={[
                        tType((p.source === "circle" ? "circle" : p.type) as Parameters<typeof tType>[0]),
                        p.valued_on && t("list.valuedOn", { date: date(p.valued_on) }),
                        p.currency !== worth.currency && money(p.amount, p.currency),
                    ].filter(Boolean).join(" · ")}
                    below={p.valued_on && p.valued_on < staleBefore && <Tag tone="accent">{t("list.stale")}</Tag>}
                    onPress={href ? () => router.push(href) : undefined}
                >
                    <Text>{p.value === null ? t("list.noRate") : money(p.value, worth.currency)}</Text>
                </LinkRow>;
            })}
        </Sheet>
    );
}

function Closed({ items }: { items: NetWorthItem[] }) {
    const t = useTranslations("networth.list");
    const { date } = useFormat();
    const [open, setOpen] = useState(false);
    if (items.length === 0) return null;
    return (
        <View style={{ gap: 6 }}>
            <LinkButton label={`${t("closed")} (${items.length})`} onPress={() => setOpen(!open)} />
            {open && <Sheet>{items.map((i) => <LinkRow key={i.id} label={i.name} detail={t("closedOn", { date: date(i.closed_on ?? "") })} onPress={() => router.push({ pathname: "/varlik", params: { id: i.id } })} />)}</Sheet>}
        </View>
    );
}
