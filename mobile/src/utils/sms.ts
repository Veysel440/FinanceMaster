import type { SmsPreviewItem } from "@/api/types";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";

/** Listede "yok" seçeneğinin değeri. */
export const NONE = 0;

/** SMS başına kullanıcının seçimleri. */
export type SmsPick = {
    include: boolean;
    /** Düzenli kayıtla farklı tutarda eşleşen SMS'te ne yapılacağı; seçim zorunludur. */
    answer: "correct" | "record" | "skip" | null;
    type: "income" | "expense" | null;
    amountIndex: number | null;
    manual: string;
    account: number | null;
    category: number | null;
    date: string;
    description: string;
    merchant: number | null;
    project: number;
    /** Beklenen düzenli ödemeyi karşılasın. */
    link: boolean;
};

export type SmsMissing = SmsPreviewItem["missing"][number];

export const isSelectable = (item: SmsPreviewItem) => item.status === "ready" || item.status === "needs_input";

export function startPick(item: SmsPreviewItem): SmsPick {
    return {
        // Olası tekrar kendiliğinden seçilmez; kullanıcı bilerek işaretler.
        include: item.status === "ready" && !item.possible_duplicate,
        answer: null,
        type: item.type,
        amountIndex: item.amount_index,
        manual: "",
        account: item.account_id,
        category: item.category_id,
        date: item.date ?? "",
        description: item.description ?? "",
        merchant: item.merchant_group,
        project: item.project_id ?? NONE,
        link: true,
    };
}

/** Kaydedilecekse sunucuya gönderilecek iş; atlanıyorsa null. */
export function actionOf(item: SmsPreviewItem, pick: SmsPick) {
    if (!isSelectable(item)) return null;
    if (item.recurring) return pick.answer === "correct" || pick.answer === "record" ? pick.answer : null;
    return pick.include ? (item.action ?? "record") : null;
}

/** Seçime göre hâlâ eksik alanlar; sunucunun `missing` listesiyle aynı kurallar. */
export function missingOf(item: SmsPreviewItem, pick: SmsPick, accountCurrency: string | undefined): SmsMissing[] {
    const missing: SmsMissing[] = [];
    if (accountCurrency === undefined) missing.push("account");
    if (item.action === "reverse") return missing;
    if (pick.answer !== "correct") {
        if (pick.category === null) missing.push("category");
        if (pick.type === null) missing.push("type");
    }
    if (pick.manual.trim() === "") {
        const chosen = item.amounts.find((a) => a.index === pick.amountIndex);
        if (chosen === undefined) missing.push("amount");
        else if (accountCurrency !== undefined && chosen.currency !== accountCurrency) missing.push("currency");
    }
    return missing;
}

/** Kaydetme isteğinin tek kalemi. Projesi olmayan kullanıcıda `project_id` hiç gönderilmez. */
export function smsBody(item: SmsPreviewItem, pick: SmsPick, message: string, hasProjects: boolean) {
    const action = actionOf(item, pick);
    const base = { message, action, account_id: pick.account, category_id: pick.category, date: pick.date };
    // İptalde önizlemede gösterilen harcama geri alınır; sunucu yeniden aramaz.
    if (action === "reverse") return { ...base, ...(item.reversal_of && { reversal_of: item.reversal_of.transaction_id }) };
    return {
        ...base,
        type: pick.type,
        ...(pick.manual.trim() === "" ? { amount_index: pick.amountIndex } : { amount: normalizeAmountInput(pick.manual) }),
        ...(pick.merchant !== null && { merchant_group: pick.merchant }),
        description: pick.description.trim() || null,
        ...(action === "correct" && { transaction_id: item.recurring?.transaction_id }),
        ...(action === "record" && hasProjects && { project_id: pick.project || null }),
        ...(action === "record" && item.expected && pick.link && { recurring_rule_id: item.expected.rule_id, recurring_occurrence_on: item.expected.date }),
    };
}
