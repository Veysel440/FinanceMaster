"use client";

import React, { useState } from "react";
import { useTranslations } from "next-intl";
import DashboardCards from "@/components/DashboardCards";
import { CategoryBars, TrendChart } from "@/components/Charts";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { PageHeader, Sheet } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { breakdownRows, Period, reportApi, trendRows } from "@/api/reports";

const PERIODS: Period[] = ["daily", "weekly", "monthly", "yearly"];

export default function Reports() {
    const t = useTranslations("reports");
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";
    const [period, setPeriod] = useState<Period>("monthly");

    const { data, loading, error, reload } = useApi(["ledger", "reports", period], async () => {
        const [summary, trend, breakdown] = await Promise.all([
            reportApi.summary(period),
            reportApi.trend(12),
            reportApi.categoryBreakdown(period),
        ]);
        return { summary, trend: trendRows(trend), breakdown: breakdownRows(breakdown) };
    }, { keepPrevious: true });

    const periodLabel = t(`periods.${period}`);

    return (
        <div className="settle">
            <PageHeader
                title={t("title")}
                action={
                    <div role="radiogroup" aria-label={t("periodGroup")} className="inline-flex rounded-[3px] border border-rule-strong bg-sheet p-0.5">
                        {PERIODS.map((p) => (
                            <button
                                key={p}
                                type="button"
                                role="radio"
                                aria-checked={period === p}
                                onClick={() => setPeriod(p)}
                                className={`rounded-[2px] px-3 py-1.5 text-sm transition-colors ${period === p ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"}`}
                            >
                                {t(`periods.${p}`)}
                            </button>
                        ))}
                    </div>
                }
            />

            {loading && <LoadingState rows={6} />}
            {error && <ErrorState message={error} onRetry={reload} />}

            {data && !loading && (
                <div className="space-y-6">
                    <div className="grid gap-6 lg:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
                        <Sheet title={periodLabel} id="ozet">
                            <div className="px-4 pt-1 pb-4">
                                <DashboardCards summary={data.summary} currency={currency} locale={locale} title={t("summaryTitle", { period: periodLabel })} />
                            </div>
                        </Sheet>
                        <Sheet title={t("byCategory")} id="kategori" aside={<span className="text-xs text-ink-3">{periodLabel}</span>}>
                            <div className="px-4 py-2">
                                <CategoryBars rows={data.breakdown} currency={currency} locale={locale} />
                            </div>
                        </Sheet>
                    </div>
                    <Sheet title={t("monthlyTrend")} id="trend" aside={<span className="text-xs text-ink-3">{t("last12Months")}</span>}>
                        <div className="p-4">
                            <TrendChart rows={data.trend} currency={currency} locale={locale} />
                        </div>
                    </Sheet>
                </div>
            )}
        </div>
    );
}
