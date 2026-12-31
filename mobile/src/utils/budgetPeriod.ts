import { shiftMonth } from "@shared/utils/calendar.ts";

/** Dönem başlangıcı tatile gelirse; sunucudaki BudgetPeriods::SHIFTS ile aynı. */
export const PERIOD_SHIFTS = ["none", "before", "after"] as const;

/** Önceki dönemde bütçesi olup `month` döneminde olmayan kategori sayısı ("2026-12"). */
export function copyableBudgets(budgets: { month: string; category_id: number }[], month: string): number {
    const of = (m: string) => budgets.filter((b) => b.month.startsWith(m)).map((b) => b.category_id);
    const existing = of(month);
    return of(shiftMonth(month, -1)).filter((id) => !existing.includes(id)).length;
}

/** Yeni dönemin başlamasına kalan gün; bugün dahil (BudgetPeriod::daysUntilNext). */
export const daysUntilNext = (today: string, end: string) => Math.round((Date.parse(end) - Date.parse(today)) / 86_400_000) + 1;
