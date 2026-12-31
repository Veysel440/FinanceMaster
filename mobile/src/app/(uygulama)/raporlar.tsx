import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { PeriodReport } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Amount, Empty, Line, LinkButton, Loaded, Segments, Sheet, Text } from "@/ui";
import { Bars } from "@/ui/CategoryBars";
import { DateField } from "@/ui/DateField";
import { Page } from "@/ui/Page";
import { TrendChart } from "@/ui/TrendChart";
import { addDays, isoDate } from "@/utils/format";
import { customRange } from "@/utils/report";

const PERIODS = ["daily", "weekly", "monthly", "yearly"] as const;
type Period = (typeof PERIODS)[number] | "custom";

const CURRENCIES = ["TRY", "USD", "EUR"] as const;

/** Dönemin özeti; aynı sayıda günlük önceki dönemle kıyaslanır. Hesapları sunucu yapar. */
export default function Reports() {
    const t = useTranslations("reports");
    const tWeb = useTranslations("web.reports");
    const tCash = useTranslations("cashflow");
    const { user } = useAuth();
    const main = user?.currency ?? "TRY";
    const today = isoDate(new Date());
    const [period, setPeriod] = useState<Period>("monthly");
    const [custom, setCustom] = useState({ from: `${today.slice(0, 7)}-01`, to: today });
    const [currency, setCurrency] = useState<string>(main);
    const range = period === "daily" ? { from: today, to: today } : custom;
    const query = { currency, ...(period === "daily" || period === "custom" ? { period: "custom", ...range } : { period: { weekly: "week", monthly: "month", yearly: "year" }[period] }) };
    const report = useQuery({ queryKey: ["ledger", "reports", query, today], queryFn: ({ signal }) => getData<PeriodReport>("/reports/period", query, signal) });

    return (
        <Page back title={t("title")} onRefresh={report.refetch}>
            <Segments<Period> label={t("periodGroup")} value={period} onChange={setPeriod} options={PERIODS.map((p) => ({ value: p, label: t(`periods.${p}`) }))} />
            <LinkButton label={tWeb("custom")} expanded={period === "custom"} onPress={() => setPeriod(period === "custom" ? "monthly" : "custom")} />
            {period === "custom" && (
                <View style={{ gap: 12 }}>
                    <DateField label={tWeb("from")} value={custom.from} onChange={(from) => setCustom(customRange(from, custom.to))} min="2000-01-01" max={today} />
                    <DateField label={tWeb("to")} value={custom.to} onChange={(to) => setCustom({ ...custom, to })} min={custom.from} max={addDays(custom.from, 365)} />
                    <Text size="small" tone="ink3">{tWeb("customHint")}</Text>
                </View>
            )}
            <Loaded query={report}>
                {(data) => (
                    <>
                        {(data.other_currency_count > 0 || currency !== main) && (
                            <View style={{ gap: 6 }}>
                                <Segments<string> label={tCash("currency")} value={currency} onChange={setCurrency} options={CURRENCIES.map((c) => ({ value: c, label: c }))} />
                                {data.other_currency_count > 0 && <Text size="small" tone="ink3">{tWeb("otherCurrency", { count: data.other_currency_count })}</Text>}
                            </View>
                        )}
                        <Totals report={data} />
                        <Categories report={data} />
                        <Sheet title={t("monthlyTrend")}>
                            <TrendChart trend={{ currency: data.currency, labels: data.trend.map((m) => m.month), income_amounts: data.trend.map((m) => m.income), expense_amounts: data.trend.map((m) => m.expense) }} />
                        </Sheet>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

/** "önceki döneme göre %12 arttı"; önceki dönem sıfırsa "yoktu", ikisi de sıfırsa boş. */
function useChange() {
    const t = useTranslations("web.reports");
    return (percent: number | null, now: string) => {
        if (percent === null) return minorOf(now) === 0 ? undefined : t("newThisPeriod");
        return percent === 0 ? t("same") : t(percent > 0 ? "up" : "down", { pct: Math.abs(percent) });
    };
}

function Totals({ report: r }: { report: PeriodReport }) {
    const t = useTranslations("web.reports");
    const tCharts = useTranslations("common.charts");
    const { date, signed } = useFormat();
    const { hidden } = usePreferences();
    const change = useChange();
    // Oranlar da tutarları ele verir: gizlilik modunda yazılmaz.
    const shown = (hint?: string) => (hidden ? undefined : hint);
    return (
        <View style={{ gap: 8 }}>
            <View>
                <Text font="strong">{t("range", { from: date(r.from), to: date(r.to) })}</Text>
                <Text size="small" tone="ink3">{t("compare", { from: date(r.compared_from), to: date(r.compared_to) })}</Text>
            </View>
            <Sheet>
                <Line label={t("income")} hint={shown(change(r.income_change, r.income))}><Amount value={r.income} currency={r.currency} kind="income" /></Line>
                <Line label={t("expense")} hint={shown(change(r.expense_change, r.expense))}><Amount value={r.expense} currency={r.currency} kind="expense" /></Line>
                <Line label={t("net")} hint={shown(t("prevNet", { amount: signed(r.previous_net, r.currency) }))}><Amount value={r.net} currency={r.currency} font="strong" tone={minorOf(r.net) < 0 ? "danger" : "ink"} /></Line>
                <Line label={t("savingRate")} last><Text font="strong">{hidden ? "••" : r.saving_rate === null ? t("noIncome") : tCharts("sharePercent", { value: String(r.saving_rate) })}</Text></Line>
            </Sheet>
        </View>
    );
}

function Categories({ report: r }: { report: PeriodReport }) {
    const t = useTranslations("reports");
    const tWeb = useTranslations("web.reports");
    const tCharts = useTranslations("common.charts");
    const { money } = useFormat();
    const { hidden } = usePreferences();
    const change = useChange();
    return (
        <Sheet title={t("byCategory")}>
            {r.categories.length === 0 && <Empty title={tWeb("empty", { currency: r.currency })} />}
            {!hidden && (r.rising || r.falling) && (
                <View style={{ paddingHorizontal: 16, paddingTop: 12, gap: 2 }}>
                    {(["rising", "falling"] as const).map((key) => {
                        const row = r[key];
                        return row && <Text key={key} size="small" tone="ink2">{tWeb(key, { name: row.name, amount: money(row.amount, r.currency) })}</Text>;
                    })}
                </View>
            )}
            <Bars currency={r.currency} rows={r.categories.map((c) => ({ name: c.name, minor: minorOf(c.amount), note: tCharts("sharePercent", { value: String(c.share) }), hint: change(c.change, c.amount) }))} />
        </Sheet>
    );
}
