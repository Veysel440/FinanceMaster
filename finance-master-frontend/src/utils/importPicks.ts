import type { ImportRow } from "@/api/types";

/** Satır başına kullanıcı seçimi: aktarılsın mı, hangi kategoriye. */
export type RowPick = { include: boolean; category: string };
export type RowPicks = Record<number, RowPick>;

/**
 * Önizleme gelince varsayılan seçim: hatasız, tekrar olmayan ve kesin satırlar,
 * önerilen kategoriyle. Belirsiz satırı (ADR 0046) kullanıcı kendisi seçer.
 */
export function initialPicks(rows: ImportRow[]): RowPicks {
    return Object.fromEntries(
        rows.map((r) => [r.line, { include: r.error === null && !r.duplicate && !r.uncertain, category: r.category_id ? String(r.category_id) : "" }]),
    );
}

const SAME_ROW = ["date", "type", "amount"] as const;
const SAME_STATE = ["error", "duplicate", "uncertain"] as const;

/**
 * Aynı dosya yeniden önizlenince kullanıcının seçimi: aynı satırda kategori
 * korunur; satırın durumu değiştiyse (ör. artık "zaten var") alınıp alınmayacağı
 * yeniden varsayılana döner.
 */
export function keepPicks(before: ImportRow[], picks: RowPicks, after: ImportRow[]): RowPicks {
    const fresh = initialPicks(after);
    const old = new Map(before.map((r) => [r.line, r]));
    for (const row of after) {
        const was = old.get(row.line);
        const pick = picks[row.line];
        if (!was || !pick || SAME_ROW.some((k) => was[k] !== row[k])) continue;
        fresh[row.line] = {
            include: SAME_STATE.every((k) => was[k] === row[k]) ? pick.include : fresh[row.line].include,
            category: pick.category || fresh[row.line].category,
        };
    }
    return fresh;
}
