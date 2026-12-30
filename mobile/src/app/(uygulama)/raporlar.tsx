import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { CategoryBreakdown, Summary, Trend } from "@/api/types";
import { Amount, Line, Loaded, Segments, Sheet } from "@/ui";
import { CategoryBars } from "@/ui/CategoryBars";
import { Page } from "@/ui/Page";
import { TrendChart } from "@/ui/TrendChart";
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
