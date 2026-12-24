import type { Budget } from "@/api/types";
import { minorOf } from "./money.ts";

const NEAR_PERCENT = 80;

/**
 * Bütçenin durumu, kuruşla. Sınır, önceki dönemlerden devreden dahil tutardır
 * (ADR 0041); büyük bir aşım devrettiyse sıfır ya da eksi olabilir, o zaman
 * aşılmış bütçe %100 sayılır (arka uçtaki BudgetPace ile aynı).
 */
export function budgetUsage(b: Pick<Budget, "amount" | "rollover" | "status">) {
    const limit = minorOf(b.rollover?.available ?? b.amount);
    const spent = minorOf(b.status?.spent);
    const exceeded = spent > limit;
    const percent = limit > 0 ? Math.max(0, Math.floor((spent * 100) / limit)) : exceeded ? 100 : 0;
    return { limit, spent, remaining: limit - spent, percent, exceeded, near: !exceeded && percent >= NEAR_PERCENT };
}

/** Para birimi başına harcanan ve sınır; farklı birimler toplanmaz. */
export function budgetTotals(budgets: Pick<Budget, "amount" | "currency" | "rollover" | "status">[]) {
    const totals = new Map<string, { currency: string; spent: number; limit: number }>();
    for (const b of budgets) {
        const { spent, limit } = budgetUsage(b);
        const sum = totals.get(b.currency) ?? { currency: b.currency, spent: 0, limit: 0 };
        totals.set(b.currency, { ...sum, spent: sum.spent + spent, limit: sum.limit + limit });
    }
    return [...totals.values()].sort((a, b) => a.currency.localeCompare(b.currency));
}

/** Bütçenin sayıldığı günler: maaş gününden başlayabilir (ADR 0039); bilinmiyorsa takvim ayı. */
export function budgetPeriod(b: Pick<Budget, "month" | "period">): { start: string; end: string } {
    if (b.period) return b.period;
    const [y, m] = b.month.split("-").map(Number);
    const month = b.month.slice(0, 7);
    return { start: `${month}-01`, end: `${month}-${new Date(Date.UTC(y, m, 0)).getUTCDate()}` };
}

const daysBetween = (from: string, to: string) => Math.round((Date.parse(to) - Date.parse(from)) / 86_400_000);

/** Dönemin geçen kısmı (0–1), bugün dahil; bugün dönemin içinde değilse undefined. */
export function periodProgress({ start, end }: { start: string; end: string }, today: string): number | undefined {
    if (today < start || today > end) return undefined;
    return (daysBetween(start, today) + 1) / (daysBetween(start, end) + 1);
}
