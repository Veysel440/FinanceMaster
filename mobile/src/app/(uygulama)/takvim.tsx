import { useQuery } from "@tanstack/react-query";
import { router, type Href } from "expo-router";
import React, { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { busiestWeek, byDate, monthGrid, monthTotals } from "@shared/utils/calendar.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { CalendarDay, CalendarEvent, CalendarMonth } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Line, LinkButton, Loaded, Sheet, Text } from "@/ui";
import { MonthNav } from "@/ui/MonthNav";
import { Page } from "@/ui/Page";
import { usePerson } from "@/ui/usePerson";
import { isoDate, weekdayNames } from "@/utils/format";

export default function Calendar() {
    const t = useTranslations("calendar");
    const tWeb = useTranslations("web.calendar");
    const { user } = useAuth();
    const { money, month: monthName, weekday } = useFormat();
    const today = isoDate(new Date());
    const thisMonth = today.slice(0, 7);
    const [month, setMonth] = useState(thisMonth);
    const [selected, setSelected] = useState(today);
    const calendar = useQuery({ queryKey: ["ledger", "calendar", month], queryFn: ({ signal }) => getData<CalendarMonth>("/calendar", { month }, signal) });
    const { days, events } = byDate(calendar.data);
    const currency = user?.currency ?? "TRY";
    const busiest = busiestWeek(calendar.data?.events ?? [], month, currency, today);

    const goTo = (next: string) => {
        setMonth(next);
        setSelected(next === thisMonth ? today : `${next}-01`);
    };

    return (
        <Page back title={t("title")} onRefresh={calendar.refetch} action={month === thisMonth ? undefined : <LinkButton label={t("nav.today")} onPress={() => goTo(thisMonth)} />}>
            <MonthNav month={month} onChange={goTo} />
            <View style={{ gap: 12 }}>
                <Grid month={month} days={days} events={events} today={today} selected={selected} busiest={busiest?.week} onSelect={setSelected} />
                <Marks busiest={busiest !== null} />
                {busiest && <Text size="small" tone="ink2">{tWeb("busiestNote", { amount: money(fromMinor(busiest.amount), currency) })}</Text>}
            </View>
            <Loaded query={calendar}>
                {(data) => {
                    const totals = monthTotals(data, currency, today);
                    return (
                        <>
                            <DayDetail title={weekday(selected)} days={days.get(selected) ?? []} events={events.get(selected) ?? []} />
                            <Sheet title={t("summary.label", { month: monthName(month) })}>
                                <Line label={t("summary.income")}><Amount value={fromMinor(totals.income)} currency={currency} tone="income" /></Line>
                                <Line label={t("summary.expense")}><Amount value={fromMinor(totals.expense)} currency={currency} /></Line>
                                <Line label={t("summary.plannedIncome")}><Amount value={fromMinor(totals.plannedIncome)} currency={currency} tone="ink2" /></Line>
                                <Line label={t("summary.plannedExpense")} last><Amount value={fromMinor(totals.plannedExpense)} currency={currency} tone="ink2" /></Line>
                            </Sheet>
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

type ByDay<T> = Map<string, T[]>;

function Grid({ month, days, events, today, selected, busiest, onSelect }: { month: string; days: ByDay<CalendarDay>; events: ByDay<CalendarEvent>; today: string; selected: string; busiest?: number; onSelect: (day: string) => void }) {
    const colors = useColors();
    const { locale } = usePreferences();
    return (
        <View style={{ borderWidth: 1, borderColor: colors.rule, borderRadius: 4, backgroundColor: colors.sheet, overflow: "hidden" }}>
            <View accessible={false} importantForAccessibility="no-hide-descendants" style={{ flexDirection: "row", borderBottomWidth: 1, borderColor: colors.rule, paddingVertical: 6 }}>
                {weekdayNames(locale).map((name) => <Text key={name} size="small" tone="ink3" numberOfLines={1} style={{ flex: 1, textAlign: "center" }}>{name}</Text>)}
            </View>
            {monthGrid(month).map((week, i) => (
                <View key={i} style={{ flexDirection: "row", borderWidth: 2, borderColor: i === busiest ? `${colors.accent}99` : "transparent" }}>
                    {week.map((day, j) =>
                        day === null ? (
                            <View key={j} style={{ flex: 1, height: 52, backgroundColor: colors.paper2, opacity: 0.5 }} />
                        ) : (
                            <DayCell key={day} day={day} days={days.get(day) ?? []} events={events.get(day) ?? []} isToday={day === today} isPast={day < today} isSelected={day === selected} onPress={() => onSelect(day)} />
                        ),
                    )}
                </View>
            ))}
        </View>
    );
}

function DayCell({ day, days, events, isToday, isPast, isSelected, onPress }: { day: string; days: CalendarDay[]; events: CalendarEvent[]; isToday: boolean; isPast: boolean; isSelected: boolean; onPress: () => void }) {
    const t = useTranslations("calendar.grid");
    const colors = useColors();
    const { money, weekday } = useFormat();
    const details = [
        ...days.flatMap((d) => [
            minorOf(d.income) > 0 && t("income", { amount: money(d.income, d.currency) }),
            minorOf(d.expense) !== 0 && t(minorOf(d.expense) > 0 ? "expense" : "refund", { amount: money(d.expense, d.currency) }),
        ]),
        events.length > 0 && t("events", { count: events.length }),
    ].filter(Boolean).join(", ");

    return (
        <Pressable
            accessibilityRole="button"
            accessibilityState={{ selected: isSelected }}
            accessibilityLabel={t("dayLabel", { date: isToday ? `${weekday(day)}, ${t("today")}` : weekday(day), details: details || t("nothing") })}
            onPress={onPress}
            style={{ flex: 1, height: 52, alignItems: "center", paddingTop: 5, gap: 4, borderWidth: 1.5, borderColor: isSelected ? colors.accent : "transparent", backgroundColor: isSelected ? colors.accentWash : "transparent" }}
        >
            <View style={{ minWidth: 26, height: 24, paddingHorizontal: 4, borderRadius: 12, alignItems: "center", justifyContent: "center", backgroundColor: isToday ? colors.accent : "transparent" }}>
                <Text font={isToday ? "strong" : "text"} style={{ fontSize: 15, color: isToday ? colors.accentInk : isPast ? colors.ink2 : colors.ink }}>{Number(day.slice(8))}</Text>
            </View>
            <View style={{ flexDirection: "row", gap: 3, height: 8 }}>
                {days.some((d) => minorOf(d.income) > 0) && <Mark kind="income" />}
                {days.some((d) => minorOf(d.expense) > 0) && <Mark kind="expense" />}
                {events.some((e) => e.kind !== "goal_deadline" && e.kind !== "card_due") && <Mark kind="planned" />}
                {events.some((e) => e.kind === "goal_deadline") && <Mark kind="goal" />}
                {events.some((e) => e.kind === "card_due") && <Mark kind="cardDue" />}
            </View>
        </Pressable>
    );
}

type MarkKind = "income" | "expense" | "planned" | "goal" | "cardDue";

/** Günün işaretleri renkle birlikte biçimle de ayrılır. */
function Mark({ kind }: { kind: MarkKind }) {
    const colors = useColors();
    const shape = {
        income: { borderRadius: 4, backgroundColor: colors.income },
        expense: { borderRadius: 4, backgroundColor: colors.ink },
        planned: { borderRadius: 4, borderWidth: 1.5, borderColor: colors.accent },
        goal: { backgroundColor: colors.accent, transform: [{ rotate: "45deg" }] },
        cardDue: { borderWidth: 1.5, borderColor: colors.ink },
    }[kind];
    return <View style={[{ width: 7, height: 7 }, shape]} />;
}

function Marks({ busiest }: { busiest: boolean }) {
    const t = useTranslations("calendar.legend");
    const tWeb = useTranslations("web.calendar");
    const colors = useColors();
    return (
        <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 14, rowGap: 6 }}>
            {(["income", "expense", "planned", "goal", "cardDue"] as const).map((kind) => (
                <View key={kind} style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                    <Mark kind={kind} />
                    <Text size="small" tone="ink2">{t(kind)}</Text>
                </View>
            ))}
            {busiest && (
                <View style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                    <View style={{ width: 16, height: 12, borderWidth: 2, borderColor: `${colors.accent}99` }} />
                    <Text size="small" tone="ink2">{tWeb("busiest")}</Text>
                </View>
            )}
        </View>
    );
}

const KIND_LABEL = { goal_deadline: "goalDeadline", card_due: "cardDue", recurring: "recurring", installment: "installment", loan: "loan", debt: "debt", receivable: "receivable", cancel_by: "cancel_by", rent_renewal: "rent_renewal", return_by: "return_by", warranty_end: "warranty_end", vehicle_tax: "vehicle_tax", inspection_end: "inspection_end", exhaust_end: "exhaust_end", insurance_end: "insurance_end", casco_end: "casco_end", rent_tax_filing: "rent_tax_filing", rent_tax_second: "rent_tax_second", zakat_due: "zakat_due", stock_ipo: "stock_ipo", stock_dividend: "stock_dividend", stock_report: "stock_report", circle: "circle", circle_turn: "circle_turn", deposit: "deposit" } as const;

function eventHref({ kind, ref_id: id }: CalendarEvent): Href | null {
    // shortcut: telefonda zekât sayfası yok; 3. aşamada eklenince oraya gitsin.
    if (kind === "zakat_due") return null;
    if (kind === "deposit") return "/vadeli-hesaplar";
    if (kind === "stock_ipo" || kind === "stock_dividend" || kind === "stock_report") return "/borsa-gunleri";
    if (kind === "circle" || kind === "circle_turn") return "/gunler";
    if (kind === "rent_tax_filing" || kind === "rent_tax_second") return { pathname: "/kira-beyani", params: { year: id } };
    if (kind === "vehicle_tax" || kind === "inspection_end" || kind === "exhaust_end" || kind === "insurance_end" || kind === "casco_end") return "/araclar";
    if (kind === "rent_renewal") return "/kiralar";
    if (kind === "return_by" || kind === "warranty_end") return "/garantiler";
    if (kind === "recurring" || kind === "cancel_by") return { pathname: "/kural", params: { id } };
    if (kind === "goal_deadline") return { pathname: "/hedef", params: { id } };
    if (kind === "loan") return { pathname: "/kredi", params: { id } };
    if (kind === "debt" || kind === "receivable") return { pathname: "/kisi-borcu", params: { id } };
    return "/kartlar";
}

function DayDetail({ title, days, events }: { title: string; days: CalendarDay[]; events: CalendarEvent[] }) {
    const t = useTranslations("calendar.day");
    const tPaid = useTranslations();
    const colors = useColors();
    const { money } = useFormat();
    const person = usePerson();
    const row = { minHeight: 52, paddingHorizontal: 16, paddingVertical: 8, flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12, borderBottomWidth: 1, borderColor: colors.rule } as const;

    return (
        <Sheet title={title}>
            {days.length === 0 && events.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("empty")}</Text>}
            {days.map((d) => (
                <React.Fragment key={d.currency}>
                    {minorOf(d.income) > 0 && <Line label={t("income")}><Amount value={d.income} currency={d.currency} kind="income" font="strong" /></Line>}
                    {minorOf(d.expense) !== 0 && <Line label={t(minorOf(d.expense) > 0 ? "expense" : "refund")}><Amount value={d.expense} currency={d.currency} kind="expense" font="strong" /></Line>}
                </React.Fragment>
            ))}
            {events.map((e, i) => {
                const href = eventHref(e);
                return (
                    <Pressable key={i} accessibilityRole={href === null ? undefined : "button"} disabled={href === null} onPress={() => href !== null && router.push(href)} style={({ pressed }) => [row, { backgroundColor: pressed ? colors.paper2 : "transparent" }]}>
                        <View style={{ flex: 1, gap: 2 }}>
                            <Text numberOfLines={2}>{e.kind === "debt" || e.kind === "receivable" ? person(e.title) : e.title}</Text>
                            <Text size="small" tone={e.kind === "card_due" || e.kind === "cancel_by" || e.kind === "return_by" ? "danger" : "ink3"}>{t(KIND_LABEL[e.kind])}</Text>
                        </View>
                        {e.kind === "goal_deadline" ? (
                            <Text size="small" tone="ink2">{minorOf(e.amount) > 0 ? t("remaining", { amount: money(e.amount ?? 0, e.currency) }) : t("goalDone")}</Text>
                        ) : e.remaining !== null && minorOf(e.remaining) === 0 && minorOf(e.amount) > 0 ? (
                            <Text size="small" tone="ink2">{tPaid("cardPaid")}</Text>
                        ) : e.amount !== null && (
                            // Kesilmiş ekstrede ödenmemiş kalan yazılır.
                            <Amount value={e.remaining ?? e.amount} currency={e.currency} kind={e.type ?? undefined} tone="ink2" />
                        )}
                    </Pressable>
                );
            })}
        </Sheet>
    );
}
