import React from "react";
import Link from "next/link";
import DashboardCards from "../components/DashboardCards";
import { CategoryPie, TrendChart } from "../components/Charts";
import { ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { breakdownRows, reportApi, trendRows } from "../api/reports";

export default function Dashboard() {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const { data, loading, error, reload } = useApi(async () => {
        const [summary, trend, breakdown] = await Promise.all([
            reportApi.summary("monthly"),
            reportApi.trend(12),
            reportApi.categoryBreakdown("monthly"),
        ]);
        return { summary, trend: trendRows(trend), breakdown: breakdownRows(breakdown) };
    });

    return (
        <div className="mx-auto max-w-5xl space-y-6 p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <h1 className="text-2xl font-bold">Genel Bakış</h1>
                <Link href="/transactions" className="rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                    + Yeni işlem
                </Link>
            </div>

            {loading && <LoadingState />}
            {error && <ErrorState message={error} onRetry={reload} />}

            {data && (
                <>
                    <DashboardCards summary={data.summary} currency={currency} locale={locale} />
                    <div className="grid gap-6 lg:grid-cols-3">
                        <section className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800 lg:col-span-2">
                            <h2 className="mb-2 font-semibold">Son 12 ay</h2>
                            <TrendChart rows={data.trend} currency={currency} locale={locale} />
                        </section>
                        <section className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                            <h2 className="mb-2 font-semibold">Bu ayın giderleri</h2>
                            <CategoryPie rows={data.breakdown} currency={currency} locale={locale} />
                        </section>
                    </div>
                </>
            )}
        </div>
    );
}
