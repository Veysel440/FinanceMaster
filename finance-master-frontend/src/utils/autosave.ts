import type { Goal } from "@/api/types";

export type Autosave = NonNullable<Goal["autosave"]>;

/** Otomatik birikim planının gönderilecek gövdesi (ADR 0025). */
export const autosavePayload = (a: Pick<Autosave, "mode" | "amount" | "percent" | "day" | "moves_money" | "from_account_id" | "to_account_id">, paused: boolean) => ({
    mode: a.mode,
    day: a.day,
    ...(a.mode === "fixed" ? { amount: a.amount } : { percent: a.percent }),
    // Açıkça gider: hesabı silinmiş transfer planı sessizce yalnız katkıya dönmez (ADR 0045).
    moves_money: a.moves_money,
    from_account_id: a.from_account_id,
    to_account_id: a.to_account_id,
    paused,
});
