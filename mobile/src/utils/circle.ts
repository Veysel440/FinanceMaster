import type { SavingsCircle } from "@/api/types";

/** Günde toplanabilenler (App\Models\SavingsCircle::ASSETS). */
export const ASSETS = ["try", "gold", "quarter", "half", "full", "usd", "eur"] as const satisfies SavingsCircle["asset"][];

export const FREQUENCIES = ["weekly", "biweekly", "monthly"] as const satisfies SavingsCircle["frequency"][];

/** Kalan gün bundan çoksa vurgulanmaz (resources/views/circles/partials/item.blade.php). */
export const SOON = 7;

/** İşaretlerken hesap yerine portföyü seçen değer (App\Models\SavingsCircle::PORTFOLIO). */
export const PORTFOLIO = "portfolio";

/** "4, 9" → [4, 9]; web formuyla aynı yazım. Okunamayan metin null döner, sıra sessizce düşmez. */
export function parseTurns(text: string): number[] | null {
    if (text.trim() === "") return [];
    if (!/^\s*\d{1,2}(\s*,\s*\d{1,2})*\s*$/.test(text)) return null;
    return [...new Set(text.split(",").map(Number))];
}

/**
 * Dönemin yazılabileceği hesapların birimi (SavingsCircleController::accounts ile aynı kural):
 * altın verilirken kuyumcuya ödenen TL; alınan altın hesaba girmez, null.
 */
export function accountCurrency({ currency }: Pick<SavingsCircle, "currency">, mine: boolean) {
    return currency ?? (mine ? null : "TRY");
}
