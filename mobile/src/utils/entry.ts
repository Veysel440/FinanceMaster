import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { minorOf, parseMinor } from "@shared/utils/money.ts";
import type { Transaction } from "@/api/types";

/** Ana kategori dışında en çok pay (SyncTransactionSplits::MAX). */
export const MAX_SPLITS = 10;

export type Share = { category_id: number | null; amount: string };

/** Boş bırakılan satır pay sayılmaz; yarım satırın eksiğini sunucu söyler. */
export const shareBody = (shares: Share[]) =>
    shares.filter((s) => s.category_id !== null || s.amount.trim() !== "").map((s) => ({ category_id: s.category_id, amount: normalizeAmountInput(s.amount) }));

/** Paylar ayrılınca ana kategoriye kalan, kuruş. Tutar henüz okunamıyorsa null. */
export function shareLeft(amount: string, shares: Share[]): number | null {
    const total = parseMinor(normalizeAmountInput(amount));
    return total === null ? null : shares.reduce((left, s) => left - (parseMinor(normalizeAmountInput(s.amount)) ?? 0), total);
}

export type FuelInput = { /** 0: yakıt gideri değil. */ vehicle: number; km: string; litres: string; full: boolean };

/** Yakıt alanlarının gövdesi; araç seçilmediyse yakıt bilgisi kaldırılır. Eksiği sunucu söyler. */
export const fuelBody = (fuel: FuelInput) =>
    fuel.vehicle === 0 ? { fuel_vehicle_id: null } : { fuel_vehicle_id: fuel.vehicle, fuel_km: normalizeAmountInput(fuel.km) || null, fuel_litres: normalizeAmountInput(fuel.litres) || null, fuel_full: fuel.full };

type Entry = Pick<Transaction, "type" | "amount" | "refunded_amount" | "is_reversal" | "installment_plan_id" | "loan_id" | "term_deposit_id" | "zakat_payment_id">;

/** Tutarı, tarihi, türü ve hesabı neden değişmiyor; serbestse null. Sunucunun kuralıyla aynıdır (UpdateTransaction). */
export function lockOf(entry: Entry): "reversedLocked" | "loanLocked" | "depositLocked" | "zakatLocked" | "installmentLocked" | null {
    if (minorOf(entry.refunded_amount) > 0) return "reversedLocked";
    if (entry.loan_id !== null) return "loanLocked";
    if (entry.term_deposit_id !== null) return "depositLocked";
    if (entry.zakat_payment_id !== null) return "zakatLocked";
    return entry.installment_plan_id !== null ? "installmentLocked" : null;
}

/** İade edilebilecek kalan tutar, kuruş; iade edilemeyen kayıtta 0 (Transaction::isRefundable). */
export const refundable = (entry: Entry) =>
    entry.type === "expense" && !entry.is_reversal && entry.loan_id === null && entry.installment_plan_id === null && entry.zakat_payment_id === null ? Math.max(0, minorOf(entry.amount) - minorOf(entry.refunded_amount)) : 0;
