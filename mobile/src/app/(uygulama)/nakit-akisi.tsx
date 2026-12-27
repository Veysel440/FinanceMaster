import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { Forecast } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Empty, Line, LinkButton, Loaded, Notice, Segments, Sheet, Text } from "@/ui";
import { BalanceChart } from "@/ui/BalanceChart";
import { Page } from "@/ui/Page";
import { usePerson } from "@/ui/usePerson";
import { isoDate } from "@/utils/format";

const RANGES = ["30", "60", "90"] as const;
/** Günlük harcamanın hesaplandığı tam geçmiş (CashflowForecast::VARIABLE_MONTHS). */
const FULL_HISTORY = 3;

export default function Cashflow() {
    const t = useTranslations("cashflow");
    const [days, setDays] = useState<(typeof RANGES)[number]>("30");
    const [picked, setPicked] = useState<string | null>(null);
    const forecast = useQuery({ queryKey: ["ledger", "cashflow", days], queryFn: ({ signal }) => getData<Forecast[]>("/cashflow/forecast", { days }, signal) });

    return (
        <Page back title={t("title")} onRefresh={forecast.refetch}>
            <Segments label={t("range.label")} value={days} onChange={setDays} options={RANGES.map((d) => ({ value: d, label: t("range.days", { days: d }) }))} />
            <Loaded query={forecast}>
                {(list) => {
                    const current = list.find((f) => f.currency === picked) ?? list[0];
                    if (!current) return <Sheet><Empty title={t("empty.title")} hint={t("empty.hint")} /></Sheet>;
                    return (
                        <>
                            {list.length > 1 && <Segments<string> label={t("currency")} value={current.currency} onChange={setPicked} options={list.map((f) => ({ value: f.currency, label: f.currency }))} />}
                            <ForecastView key={`${days}-${current.currency}`} forecast={current} />
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function ForecastView({ forecast: f }: { forecast: Forecast }) {
    const t = useTranslations("cashflow");
    const tCharts = useTranslations("common.charts");
    const { money, shortDay } = useFormat();
    const { hidden } = usePreferences();
    const person = usePerson();
    const today = isoDate(new Date());
    const signed = (value: string) => `${minorOf(value) < 0 ? "−" : ""}${money(value, f.currency)}`;
    const balance = (value: string) => <Amount value={value} currency={f.currency} font="strong" tone={minorOf(value) < 0 ? "danger" : "ink"} />;

    return (
        <>
            {minorOf(f.lowest.balance) < 0 && <Notice>{t("warning.negative", { date: shortDay(f.lowest.date), amount: signed(f.lowest.balance) })}</Notice>}
            {!f.has_account && <Notice tone="accent">{t("noAccount", { currency: f.currency })}</Notice>}
            {f.has_account && f.history_months < FULL_HISTORY && <Notice tone="accent">{t("history.short", { count: f.history_months, full: FULL_HISTORY })}</Notice>}
            <Sheet title={t("chart.title")}>
                {hidden ? <Text tone="ink2" style={{ padding: 16 }}>{tCharts("hidden")}</Text> : f.points.length > 0 && <BalanceChart forecast={f} />}
            </Sheet>
            <Sheet>
                <Line label={t("summary.start")} hint={minorOf(f.card_debt) > 0 ? t("summary.cardDebt", { amount: money(f.card_debt, f.currency) }) : undefined}>{balance(f.start_cash)}</Line>
                <Line label={t("summary.plannedIncome")}><Amount value={f.planned_income} currency={f.currency} kind="income" /></Line>
                <Line label={t("summary.plannedExpense")} hint={t("summary.expectedExpense", { amount: money(f.expected_expense, f.currency) })}><Amount value={f.planned_expense} currency={f.currency} kind="expense" /></Line>
                <Line label={t("summary.variable")} hint={`${t("summary.variableRange", { low: money(f.daily_variable.low, f.currency), high: money(f.daily_variable.high, f.currency) })} · ${t("history.used", { count: f.history_months })}`}>
                    <Amount value={f.daily_variable.expected} currency={f.currency} />
                </Line>
                <Line
                    last
                    label={t("summary.end", { date: shortDay(f.points[f.points.length - 1]?.date ?? today) })}
                    hint={[t("summary.endRange", { low: signed(f.end_balance.low), high: signed(f.end_balance.high) }), minorOf(f.card_debt_after) > 0 && t("summary.cardAfter", { amount: money(f.card_debt_after, f.currency), net: signed(f.end_balance.after_cards) })].filter(Boolean).join("\n")}
                >
                    {balance(f.end_balance.expected)}
                </Line>
            </Sheet>
            {f.card_payments.length > 0 && (
                <Sheet title={t("cards.title")}>
                    {f.card_payments.map((p) => <DatedRow key={`${p.account_id}-${p.date}`} date={p.date} title={p.title} notes={p.estimated ? [t("cards.estimated")] : []} amount={p.amount} currency={f.currency} type="expense" />)}
                </Sheet>
            )}
            <Sheet title={t("items.title")}>
                {f.items.length === 0 && (
                    <View style={{ padding: 16, gap: 4 }}>
                        <Text tone="ink2">{t("items.empty")}</Text>
                        <LinkButton label={t("items.emptyAction")} onPress={() => router.push("/kural")} />
                    </View>
                )}
                {f.items.map((item, i) => (
                    <DatedRow key={i} date={item.date} title={item.source === "debt" ? person(item.title) : item.title} notes={[...(item.on_card ? [t("items.onCard")] : []), ...(item.date === today ? [t("items.overdue")] : [])]} amount={item.amount} currency={f.currency} type={item.type} />
                ))}
            </Sheet>
            <Sheet title={t("method.title")}>
                <View style={{ padding: 16, gap: 10 }}>
                    {(["body", "card", "irregular"] as const).map((key) => <Text key={key} tone="ink2" style={{ lineHeight: 23 }}>{t(`method.${key}`)}</Text>)}
                </View>
            </Sheet>
        </>
    );
}

function DatedRow({ date, title, notes, amount, currency, type }: { date: string; title: string; notes: string[]; amount: string; currency: string; type: "income" | "expense" }) {
    const colors = useColors();
    const { shortDay } = useFormat();
    return (
        <View style={{ minHeight: 52, paddingHorizontal: 16, paddingVertical: 8, flexDirection: "row", alignItems: "center", gap: 12, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flex: 1, gap: 2 }}>
                <Text numberOfLines={2}>{title}</Text>
                <Text size="small" tone="ink3">{[shortDay(date), ...notes].join(" · ")}</Text>
            </View>
            <Amount value={amount} currency={currency} kind={type} />
        </View>
    );
}
