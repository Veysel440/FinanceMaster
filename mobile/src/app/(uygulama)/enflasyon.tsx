import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Inflation } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, Loaded, Select, Sheet, Text } from "@/ui";
import { Columns, Legend } from "@/ui/Columns";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

type Group = Inflation["groups"][number];
type Plans = NonNullable<Inflation["plans"]>;

const GROUPS: Group["group"][] = [
    "general", "food", "alcohol_tobacco", "clothing", "housing", "furnishing", "health",
    "transport", "communication", "recreation", "education", "restaurants", "insurance_finance", "personal_care",
];

/** Elle seçilen grubu siler; kategori yeniden adından tahmin edilir. */
const GUESS = "guess";

/** 42.576 → "42,6" */
function useRate() {
    const { locale } = usePreferences();
    return (value: number, digits = 1) => amountText(value.toFixed(digits), locale);
}

/** Kişisel enflasyon: harcama sepetinin TÜFE gruplarıyla ağırlıklı artışı. Bütün oranları sunucu hesaplar. */
export default function InflationScreen() {
    const t = useTranslations("inflation");
    const inflation = useQuery({ queryKey: ["ledger", "inflation"], queryFn: ({ signal }) => getData<Inflation>("/inflation", undefined, signal) });

    return (
        <Page back title={t("title")} onRefresh={inflation.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={inflation}>
                {(data) =>
                    data.status === "no_data" ? (
                        <Sheet><Empty title={t("noData.title")} hint={t("noData.hint")} /></Sheet>
                    ) : (
                        <>
                            <Headline data={data} />
                            {data.status === "insufficient" && <Sheet><Empty title={t("insufficient.title")} hint={t("insufficient.hint", { min: 3, months: data.expense_months ?? 0 })} /></Sheet>}
                            {data.status === "ok" && (
                                <>
                                    <Monthly series={data.series} />
                                    <Basket groups={data.groups} currency={data.currency} />
                                    {data.purchasing && <Purchasing purchasing={data.purchasing} currency={data.currency} />}
                                    {data.threshold && <Threshold threshold={data.threshold} currency={data.currency} />}
                                </>
                            )}
                            {data.plans && (
                                <>
                                    <Goals plans={data.plans} currency={data.currency} />
                                    <Budgets plans={data.plans} currency={data.currency} />
                                </>
                            )}
                        </>
                    )
                }
            </Loaded>
        </Page>
    );
}

function Headline({ data }: { data: Inflation }) {
    const t = useTranslations("inflation");
    const colors = useColors();
    const { month } = useFormat();
    const rate = useRate();
    const { personal, official, from, period, months } = data;
    if (official === null || from === null || period === null) return null;
    const gap = personal ? personal.change - official.change : 0;

    return (
        <View style={{ gap: 14 }}>
            <Text size="small" tone="ink3">{t("window", { from: month(from), to: month(period), months })}</Text>
            {([["personal", personal], ["official", official]] as const).map(
                ([who, value]) =>
                    value && (
                        <View key={who} style={{ borderLeftWidth: 4, borderColor: who === "personal" ? colors.accent : colors.ruleStrong, paddingLeft: 14, gap: 2 }}>
                            <Text size="small" tone="ink2" font="strong">{t(`headline.${who}`)}</Text>
                            <Text size="hero" font="serif" tone={who === "personal" ? "accent" : "ink"} style={{ fontVariant: ["lining-nums"] }}>%{rate(value.change)}</Text>
                            {months < 12 && <Text size="small" tone="ink3">{t("headline.annualized", { value: rate(value.annualized) })}</Text>}
                        </View>
                    ),
            )}
            {personal && <Text tone="ink2">{t(`headline.${Math.abs(gap) < 0.05 ? "same" : gap > 0 ? "higher" : "lower"}`, { points: rate(Math.abs(gap)) })}</Text>}
        </View>
    );
}

/** Aylık seyir: her ay için iki sütun; seçilen ayın oranları üstte yazar. */
function Monthly({ series }: { series: Inflation["series"] }) {
    const t = useTranslations("inflation.chart");
    const colors = useColors();
    const { month, shortMonth } = useFormat();
    const rate = useRate();
    const [picked, setPicked] = useState<string | null>(null);
    const current = series.find((r) => r.period === picked) ?? series.at(-1);
    if (current === undefined) return null;
    const both = (r: typeof current) => `${t("personal")} %${rate(r.personal, 2)} · ${t("official")} %${rate(r.official, 2)}`;

    return (
        <Sheet title={t("title")}>
            <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 2 }}>
                <Text font="strong">{month(current.period)}</Text>
                <Text size="small" tone="ink2">{both(current)}</Text>
            </View>
            <Columns
                columns={series.map((r) => ({
                    key: r.period,
                    label: shortMonth(r.period),
                    spoken: `${month(r.period)}: ${both(r)}`,
                    bars: [{ minor: r.personal, color: colors.accent }, { minor: r.official, color: colors.ink }],
                }))}
                selected={current.period}
                onSelect={setPicked}
            />
            <Legend items={[{ color: colors.accent, label: t("personal") }, { color: colors.ink, label: t("official") }]} />
        </Sheet>
    );
}

function Basket({ groups, currency }: { groups: Group[]; currency: string }) {
    const t = useTranslations("inflation");
    const colors = useColors();
    const { money } = useFormat();
    const rate = useRate();
    const { busy, act } = useWrite();
    const change = (id: number, category: string, group: Group["group"] | null) =>
        act({ name: `group-${id}`, send: () => request("PUT", `/inflation/categories/${id}`, { body: { cpi_group: group } }), done: t("basket.saved", { category, group: group === null ? t("basket.guessed") : t(`groups.${group}`) }), failed: t("basket.saveFailed") });

    return (
        <Sheet title={t("basket.title")}>
            <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingTop: 12 }}>{t("basket.note")}</Text>
            {groups.map((g) => (
                <View key={g.group} style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ gap: 2 }}>
                        <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                            <Text font="strong" style={{ flexShrink: 1 }}>{t(`groups.${g.group}`)}</Text>
                            <Text font="strong" tone="accent">{t("basket.points", { value: rate(g.contribution) })}</Text>
                        </View>
                        <Text size="small" tone="ink3">{t("basket.weight")} %{rate(g.weight)} · {t("basket.change")} %{rate(g.change)}</Text>
                    </View>
                    <View style={{ height: 6, backgroundColor: colors.rule }}><View style={{ height: 6, width: `${Math.min(100, g.weight)}%`, backgroundColor: colors.accent }} /></View>
                    {g.categories.map((c) => {
                        const { id } = c;
                        const name = c.name ?? t("basket.uncategorized");
                        const detail = [money(c.spend, currency), !c.chosen && t("basket.guessed")].filter(Boolean).join(" · ");
                        if (id === null) return <Text key="none" size="small" tone="ink2">{name} · {detail}</Text>;
                        return (
                            <View key={id} style={{ opacity: busy === `group-${id}` ? 0.5 : 1 }}>
                                <Select<Group["group"] | typeof GUESS>
                                    label={`${name} · ${detail}`}
                                    options={[...(c.chosen ? [{ value: GUESS as typeof GUESS, label: t("basket.guessed") }] : []), ...GROUPS.map((value) => ({ value, label: t(`groups.${value}`) }))]}
                                    value={g.group}
                                    onChange={(value) => busy === null && value !== g.group && void change(id, name, value === GUESS ? null : value)}
                                />
                            </View>
                        );
                    })}
                </View>
            ))}
        </Sheet>
    );
}

function Purchasing({ purchasing, currency }: { purchasing: NonNullable<Inflation["purchasing"]>; currency: string }) {
    const t = useTranslations("inflation.purchasing");
    const { money, month } = useFormat();
    const rate = useRate();
    const income = purchasing.income_change;
    const months = purchasing.months.slice(-4);
    return (
        <Sheet title={t("title")}>
            <Text style={{ padding: 16 }}>{t("value", { value: Math.round(purchasing.value_of_1000) })}</Text>
            <View style={{ paddingHorizontal: 16, paddingBottom: 12, gap: 2 }}>
                <Text size="small" tone="ink2" font="strong">{t("income")}</Text>
                {income ? (
                    <>
                        <Text tone="ink2">{t("incomeNominal", { value: rate(income.nominal) })}</Text>
                        <Text font="strong" tone={income.real < 0 ? "danger" : "income"}>{t("incomeReal", { value: rate(income.real) })}</Text>
                        <Text size="small" tone="ink3">{t("incomeHint")}</Text>
                    </>
                ) : (
                    <Text size="small" tone="ink3">{t("incomeMissing")}</Text>
                )}
            </View>
            <Text size="small" tone="ink2" font="strong" style={{ paddingHorizontal: 16 }}>{t("spending")}</Text>
            {months.map((m, i) => (
                <Line key={m.period} last={i === months.length - 1} label={month(m.period)} hint={`${t("real")}: ${money(m.expense_real, currency)}`}>
                    <Text style={{ fontVariant: ["tabular-nums"] }}>{money(m.expense, currency)}</Text>
                </Line>
            ))}
        </Sheet>
    );
}

/** Dönem başındaki gelirin bugünkü karşılığı ve son üç ayın ortalaması. */
function Threshold({ threshold, currency }: { threshold: NonNullable<Inflation["threshold"]>; currency: string }) {
    const t = useTranslations("web.inflation");
    const { money } = useFormat();
    const below = minorOf(threshold.gap) < 0;
    const amount = (minor: string) => money(minor, currency);
    return (
        <Sheet title={t("threshold")}>
            <View style={{ padding: 16, gap: 8 }}>
                <Text tone="ink2">{t("thresholdNote", { base: amount(threshold.base), needed: amount(threshold.needed) })}</Text>
                <Text font="strong" tone={below ? "danger" : "income"}>{t(below ? "thresholdBelow" : "thresholdAbove", { current: amount(threshold.current), gap: amount(threshold.gap.replace("-", "")) })}</Text>
            </View>
        </Sheet>
    );
}

function Goals({ plans, currency }: { plans: Plans; currency: string }) {
    const t = useTranslations("inflation.goals");
    const colors = useColors();
    const { money, date } = useFormat();
    const rate = useRate();
    const strong = (value: string, accent = false) => <Text font="strong" tone={accent ? "accent" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{money(value, currency)}</Text>;
    return (
        <Sheet title={t("title")}>
            <Text size="small" tone="ink3" style={{ padding: 16 }}>{plans.goals.length === 0 ? t("empty") : t("note", { rate: rate(plans.expected_annual) })}</Text>
            {plans.goals.map((g) => (
                <View key={g.id} style={{ borderTopWidth: 1, borderColor: colors.rule }}>
                    <View style={{ paddingHorizontal: 16, paddingTop: 12, gap: 2 }}>
                        <Text font="strong">{g.title}</Text>
                        <Text size="small" tone="ink3">{date(g.end_date)} · {t("left", { months: g.months_left })}</Text>
                    </View>
                    <Line label={t("target")}>{strong(g.target)}</Line>
                    <Line label={t("inflated")}>{strong(g.inflated_target, true)}</Line>
                    <Line last label={t("monthly")} hint={t("monthlyPlain", { amount: money(g.monthly, currency) })}>{strong(g.monthly_inflated)}</Line>
                </View>
            ))}
        </Sheet>
    );
}

function Budgets({ plans, currency }: { plans: Plans; currency: string }) {
    const t = useTranslations("inflation");
    const colors = useColors();
    const { money, month } = useFormat();
    const rate = useRate();
    const { busy, act } = useWrite();
    const apply = (b: Plans["budgets"][number]) =>
        act({
            name: `budget-${b.budget_id}`,
            send: () => request("POST", "/budgets", { body: { category_id: b.category_id, amount: b.suggested, month: b.month } }),
            done: t("budgets.applied", { category: b.category, month: month(b.month), amount: money(b.suggested, currency) }),
            failed: t("budgets.applyFailed"),
        });
    return (
        <Sheet title={t("budgets.title")}>
            <Text size="small" tone="ink3" style={{ padding: 16 }}>{t(plans.budgets.length === 0 ? "budgets.empty" : "budgets.note")}</Text>
            {plans.budgets.map((b) => (
                <View key={b.budget_id} style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 8, borderTopWidth: 1, borderColor: colors.rule }}>
                    <View style={{ gap: 2 }}>
                        <Text font="strong">{b.category}</Text>
                        <Text size="small" tone="ink3">{t(`groups.${b.group}`)} · {t("budgets.rate", { value: rate(b.monthly_rate, 2) })}</Text>
                        <Text tone="ink2" style={{ fontVariant: ["tabular-nums"] }}>{money(b.limit, currency)} → <Text font="strong">{money(b.suggested, currency)}</Text></Text>
                    </View>
                    <Button variant="quiet" label={t("budgets.apply")} busy={busy === `budget-${b.budget_id}`} disabled={busy !== null} onPress={() => void apply(b)} />
                </View>
            ))}
        </Sheet>
    );
}
