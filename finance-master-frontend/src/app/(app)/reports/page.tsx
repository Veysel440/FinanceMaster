"use client";

import React, { useState } from "react";
import DashboardCards from "@/components/DashboardCards";
import { CategoryBars, TrendChart } from "@/components/Charts";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { PageHeader, Sheet } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { breakdownRows, Period, reportApi, trendRows } from "@/api/reports";

const PERIODS: { value: Period; label: string }[] = [
    { value: "daily", label: "Bugün" },
    { value: "weekly", label: "Bu hafta" },
    { value: "monthly", label: "Bu ay" },
    { value: "yearly", label: "Bu yıl" },
];

export default function Reports() {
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

    const periodLabel = PERIODS.find((p) => p.value === period)?.label ?? "";

    return (
        <div className="settle">
            <PageHeader
                title="Raporlar"
                action={
                    <div role="radiogroup" aria-label="Dönem" className="inline-flex rounded-[3px] border border-rule-strong bg-sheet p-0.5">
                        {PERIODS.map((p) => (
                            <button
                                key={p.value}
                                type="button"
                                role="radio"
                                aria-checked={period === p.value}
                                onClick={() => setPeriod(p.value)}
                                className={`rounded-[2px] px-3 py-1.5 text-sm transition-colors ${period === p.value ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"}`}
                            >
                                {p.label}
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
                                <DashboardCards summary={data.summary} currency={currency} locale={locale} title={`${periodLabel} özeti`} />
                            </div>
                        </Sheet>
                        <Sheet title="Kategoriye göre giderler" id="kategori" aside={<span className="text-xs text-ink-3">{periodLabel}</span>}>
                            <div className="px-4 py-2">
                                <CategoryBars rows={data.breakdown} currency={currency} locale={locale} />
                            </div>
                        </Sheet>
                    </div>
                    <Sheet title="Aylık gelir ve gider" id="trend" aside={<span className="text-xs text-ink-3">Son 12 ay</span>}>
                        <div className="p-4">
                            <TrendChart rows={data.trend} currency={currency} locale={locale} />
                        </div>
                    </Sheet>
                </div>
            )}
        </div>
    );
}
