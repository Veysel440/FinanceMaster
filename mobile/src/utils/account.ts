import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { minorOf } from "@shared/utils/money.ts";
import type { Account } from "@/api/types";

/** Hesap türü → dil dosyasındaki adı (accounts.types.*). */
export const ACCOUNT_TYPES = { bank: "bank", cash: "cash", credit_card: "creditCard", savings: "savings" } as const satisfies Record<Account["type"], string>;

export type AccountFields = Pick<Account, "name" | "type" | "currency" | "due_shift"> & Record<"opening_balance" | "card_last_four" | "statement_day" | "payment_due_days" | "credit_limit", string>;

/** Hesap formunun gövdesi. Para birimi yalnızca açılışta, kart ayarları yalnızca kredi kartında gider. */
export function accountBody(form: AccountFields, isNew: boolean) {
    return {
        name: form.name.trim(),
        type: form.type,
        // Metin olarak gider: kayan nokta yuvarlaması kuruşu bozmaz.
        opening_balance: normalizeAmountInput(form.opening_balance) || "0",
        ...(isNew ? { currency: form.currency } : {}),
        card_last_four: form.card_last_four.trim() || null,
        ...(form.type === "credit_card"
            ? {
                  statement_day: form.statement_day.trim() || null,
                  payment_due_days: form.payment_due_days.trim() || null,
                  due_shift: form.due_shift,
                  credit_limit: normalizeAmountInput(form.credit_limit) || null,
              }
            : {}),
    };
}

export type TransferFields = { amount: string; received: string; date: string; note: string };

/** Transferin gövdesi. Giren tutar yalnızca para birimleri farklıysa sorulur ve gider (ADR 0076). */
export function transferBody(from: Account, to: Account, form: TransferFields) {
    return {
        from_account_id: from.id,
        to_account_id: to.id,
        amount: normalizeAmountInput(form.amount),
        to_amount: from.currency === to.currency ? null : normalizeAmountInput(form.received),
        date: form.date,
        description: form.note.trim() || null,
    };
}

/** Bakiyelerin para birimine göre toplamı, kuruş; farklı birimler toplanmaz. */
export function balancesByCurrency(accounts: Pick<Account, "currency" | "balance">[]): [currency: string, minor: number][] {
    const totals = new Map<string, number>();
    for (const { currency, balance } of accounts) totals.set(currency, (totals.get(currency) ?? 0) + minorOf(balance));
    return [...totals];
}
