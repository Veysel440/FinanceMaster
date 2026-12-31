import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import type { CardOverview } from "@/api/types";

type Card = Pick<CardOverview, "account_id" | "currency" | "debt_minor" | "pending_installments_minor" | "limit_minor">;

/** Plana giren kartlar (App\Services\Cards\CardPayoff): borcu ya da bekleyen taksidi olan TL kartlar; limiti bilinmeyen ayrılır. */
export function payoffCards<T extends Card>(cards: T[]): { ready: T[]; withoutLimit: T[] } {
    const owed = cards.filter((c) => c.currency === "TRY" && c.debt_minor + c.pending_installments_minor !== 0);
    return { ready: owed.filter((c) => c.limit_minor !== null), withoutLimit: owed.filter((c) => c.limit_minor === null) };
}

/** Boş bırakılan oran gönderilmez: sunucu izin verilen en yüksek oranı kullanır. */
export const ratesBody = (rates: Record<number, string>) =>
    Object.entries(rates).filter(([, rate]) => rate.trim() !== "").map(([id, rate]) => ({ account_id: Number(id), rate: normalizeAmountInput(rate) }));
