import React, { useState } from "react";
import DashboardCards from "../components/DashboardCards";
import { CategoryPie, TrendChart } from "../components/Charts";
import { ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { breakdownRows, Period, reportApi, trendRows } from "../api/reports";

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

    const { data, loading, error, reload } = useApi(async () => {
        const [summary, trend, breakdown] = await Promise.all([
            reportApi.summary(period),
            reportApi.trend(12),
            reportApi.categoryBreakdown(period),
        ]);
        return { summary, trend: trendRows(trend), breakdown: breakdownRows(breakdown) };
    }, [period]);

    return (
        <div className="mx-auto max-w-5xl space-y-6 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-bold">Raporlar</h1>
                <label className="flex items-center gap-2 text-sm">
                    Dönem
                    <select
                        value={period}
                        onChange={(e) => setPeriod(e.target.value as Period)}
                        className="rounded border bg-white p-1 dark:bg-gray-800"
                    >
                        {PERIODS.map((p) => <option key={p.value} value={p.value}>{p.label}</option>)}
                    </select>
                </label>
            </div>

            {loading && <LoadingState />}
            {error && <ErrorState message={error} onRetry={reload} />}

            {data && !loading && (
                <>
                    <DashboardCards summary={data.summary} currency={currency} locale={locale} />
                    <section className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                        <h2 className="mb-2 font-semibold">Aylık trend (son 12 ay)</h2>
                        <TrendChart rows={data.trend} currency={currency} locale={locale} />
                    </section>
                    <section className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                        <h2 className="mb-2 font-semibold">Kategoriye göre giderler</h2>
                        <CategoryPie rows={data.breakdown} currency={currency} locale={locale} />
                    </section>
                </>
            )}
        </div>
    );
}
