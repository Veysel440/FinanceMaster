import type { ImportPreview, ImportRow } from "@/api/types";
import type { RowPicks } from "@shared/utils/importPicks.ts";

export type ImportChoices = {
    picks: RowPicks;
    /** Düzenli kayıtla farklı tutarda eşleşen satırda ne yapılacağı (satır → seçim); seçim zorunludur. */
    answers: Record<number, "correct" | "add" | "skip">;
    /** Beklenen ödemeyi karşılamadığı söylenen satırlar. */
    unlinked: ReadonlySet<number>;
    /** Kategorisi boş satırlar için; seçilmediyse "". */
    defaultCategory: string;
};

export const categoryOf = (row: ImportRow, { picks, defaultCategory }: ImportChoices) => picks[row.line]?.category || defaultCategory;

/** Seçimlerin sonucu: yazılacak satırlar, tutarı düzeltilecek kayıtlar ve kaydetmeyi durduran eksikler. */
export function importPlan(rows: ImportRow[], choices: ImportChoices) {
    const valid = rows.filter((r) => r.error === null);
    const add = valid.filter((r) => (r.recurring ? choices.answers[r.line] === "add" : choices.picks[r.line]?.include));
    return {
        add,
        correct: valid.filter((r) => r.recurring && choices.answers[r.line] === "correct"),
        unanswered: valid.filter((r) => r.recurring && choices.answers[r.line] === undefined).length,
        missingCategory: add.filter((r) => categoryOf(r, choices) === "").length,
        uncertainSkipped: valid.filter((r) => r.uncertain && !r.recurring && !choices.picks[r.line]?.include).length,
    };
}

export function importBody(accountId: number, preview: ImportPreview, choices: ImportChoices) {
    const { add, correct } = importPlan(preview.rows, choices);
    const { source, name } = preview.template;
    return {
        account_id: accountId,
        // Önizlemeden sonra eklenen aynı kayıtları sunucu bununla yakalar.
        as_of: preview.as_of,
        rows: add.map((r) => ({
            date: r.date,
            type: r.type,
            amount: r.amount,
            description: r.description,
            category_id: Number(categoryOf(r, choices)),
            ...(r.project_id !== null && { project_id: r.project_id }),
            ...(r.expected && !choices.unlinked.has(r.line) && { recurring_rule_id: r.expected.rule_id, recurring_occurrence_on: r.expected.date }),
        })),
        ...(correct.length > 0 && { recurring_updates: correct.map((r) => ({ transaction_id: r.recurring?.transaction_id, amount: r.amount })) }),
        // Kullanılan eşleme şablon olarak öğrenilir (dosyanın kendisi gönderilmez).
        ...(preview.mapping.date_column !== null && { template: { headers: preview.headers, mapping: preview.mapping, name: source === "guess" || source === "manual" ? null : name } }),
    };
}
