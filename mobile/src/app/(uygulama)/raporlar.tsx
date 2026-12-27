import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { CategoryBreakdown, Summary, Trend } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Empty, Line, Loaded, Segments, Sheet, Text } from "@/ui";
import { CategoryBars } from "@/ui/CategoryBars";
import { Columns, Legend } from "@/ui/Columns";
import { Page } from "@/ui/Page";
import { isoDate } from "@/utils/format";

const PERIODS = ["daily", "weekly", "monthly", "yearly"] as const;
type Period = (typeof PERIODS)[number];

export default function Reports() {
    const t = useTranslations("reports");
    const tCommon = useTranslations("common");
    const [period, setPeriod] = useState<Period>("monthly");
    const today = isoDate(new Date());

    const report = useQuery({
        queryKey: ["ledger", "reports", period, today],
        queryFn: async ({ signal }) => {
            const [summary, breakdown] = await Promise.all([getData<Summary>("/reports/summary", { period }, signal), getData<CategoryBreakdown>("/reports/category-breakdown", { period }, signal)]);
            return { summary, breakdown };
        },
    });
    const trend = useQuery({
        queryKey: ["ledger", "reports", "trend", today],
        queryFn: ({ signal }) => getData<Trend>("/reports/trend", { period: "custom", start_date: `${shiftMonth(today.slice(0, 7), -11)}-01`, end_date: today }, signal),
    });

    return (
        <Page back title={t("title")} onRefresh={() => Promise.all([report.refetch(), trend.refetch()])}>
            <Segments label={t("periodGroup")} value={period} onChange={setPeriod} options={PERIODS.map((p) => ({ value: p, label: t(`periods.${p}`) }))} />
            <Loaded query={report}>
                {({ summary, breakdown }) => (
                    <>
                        <Sheet title={t("summaryTitle", { period: t(`periods.${period}`) })}>
                            <Line label={tCommon("summary.income")}><Amount value={summary.income} currency={summary.currency} kind="income" /></Line>
                            <Line label={tCommon("summary.expense")}><Amount value={summary.expense} currency={summary.currency} kind="expense" /></Line>
                            <Line label={tCommon("summary.net")} last><Amount value={summary.balance} currency={summary.currency} font="strong" tone={minorOf(summary.balance) < 0 ? "danger" : "ink"} /></Line>
                        </Sheet>
                        <Sheet title={t("byCategory")}><CategoryBars breakdown={breakdown} /></Sheet>
                    </>
                )}
            </Loaded>
            <Loaded query={trend}>{(data) => <Sheet title={t("monthlyTrend")}><TrendChart trend={data} /></Sheet>}</Loaded>
        </Page>
    );
}

function TrendChart({ trend }: { trend: Trend }) {
    const t = useTranslations("common.charts");
    const colors = useColors();
    const { money, month: monthName, shortMonth } = useFormat();
    const { hidden } = usePreferences();
    const [picked, setPicked] = useState<string | null>(null);
    const rows = trend.labels.map((month, i) => ({ month, income: minorOf(trend.income_amounts[i]), expense: minorOf(trend.expense_amounts[i]), incomeText: trend.income_amounts[i], expenseText: trend.expense_amounts[i] }));
    const current = rows.find((r) => r.month === picked) ?? rows.at(-1);

    if (current === undefined) return <Empty title={t("trendEmptyTitle")} hint={t("trendEmptyHint")} />;
    if (hidden) return <Text tone="ink2" style={{ padding: 16 }}>{t("hidden")}</Text>;
    return (
        <>
            <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4 }}>
                <Text font="strong">{monthName(current.month)}</Text>
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 16 }}>
                    <Amount value={current.incomeText} currency={trend.currency} kind="income" />
                    <Amount value={current.expenseText} currency={trend.currency} kind="expense" />
                </View>
            </View>
            <Columns
                columns={rows.map((r) => ({
                    key: r.month,
                    label: shortMonth(r.month),
                    spoken: `${t("incomeTitle", { month: monthName(r.month), amount: money(r.incomeText, trend.currency) })}, ${t("expenseTitle", { month: monthName(r.month), amount: money(r.expenseText, trend.currency) })}`,
                    bars: [{ minor: r.income, color: colors.income }, { minor: r.expense, color: colors.ink }],
                }))}
                selected={current.month}
                onSelect={setPicked}
            />
            <Legend items={[{ color: colors.income, label: t("income") }, { color: colors.ink, label: t("expense") }]} />
        </>
    );
}
