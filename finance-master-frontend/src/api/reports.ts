import api, { unwrap } from "./axios";
import type { CategoryBreakdown, Summary, Trend } from "./types";
import { isoDate } from "../utils/format";

export type Period = "daily" | "weekly" | "monthly" | "yearly";

export type DateRange = { start_date: string; end_date: string };

/** Ayın başından bugüne; hazır "monthly" dönemi ayın ileri tarihli kayıtlarını da sayar. */
export function monthToDate(): DateRange {
    const now = new Date();
    return { start_date: isoDate(new Date(now.getFullYear(), now.getMonth(), 1)), end_date: isoDate(now) };
}

const periodParams = (period: Period | DateRange) => (typeof period === "string" ? { period } : { period: "custom", ...period });

/** Son N ayın başlangıç ve bitiş tarihleri (bu ay dahil). */
export function lastMonthsRange(months = 12) {
    const now = new Date();
    const start = new Date(now.getFullYear(), now.getMonth() - (months - 1), 1);
    return { start_date: isoDate(start), end_date: isoDate(now) };
}

export const reportApi = {
    summary: async (period: Period | DateRange = "monthly") =>
        unwrap<Summary>(await api.get("/reports/summary", { params: periodParams(period) })),

    categoryBreakdown: async (period: Period | DateRange = "monthly") =>
        unwrap<CategoryBreakdown>(await api.get("/reports/category-breakdown", { params: periodParams(period) })),

    /** Ayın günlük giderleri; month "YYYY-MM", verilmezse bu ay. */
    daily: async (month?: string) =>
        unwrap<{ month: string; days: Record<string, number> }>(await api.get("/reports/daily", { params: month ? { month } : {} })),

    /** Trend her zaman aylık gruplanır; varsayılan olarak son 12 ay. */
    trend: async (months = 12) =>
        unwrap<Trend>(await api.get("/reports/trend", { params: { period: "custom", ...lastMonthsRange(months) } })),
};

/** Trend yanıtını grafik satırlarına çevirir. */
export function trendRows(t: Trend) {
    return t.labels.map((month, i) => ({ month, income: t.income[i] ?? 0, expense: t.expense[i] ?? 0 }));
}

/** Kategori dağılımını grafik satırlarına çevirir. */
export function breakdownRows(b: CategoryBreakdown) {
    return b.labels.map((category, i) => ({ category, total: b.data[i] ?? 0 }));
}
