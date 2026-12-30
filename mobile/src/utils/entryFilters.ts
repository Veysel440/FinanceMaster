/** İşlem listesinin süzgeci; sunucunun liste ve dışa aktarma parametreleriyle aynı adlar. */
export type EntryFilters = { q?: string; type?: "income" | "expense"; account_id?: number; category_id?: number; project_id?: number; from?: string; to?: string };

export const FILTER_KEYS = ["q", "type", "account_id", "category_id", "project_id", "from", "to"] as const satisfies readonly (keyof EntryFilters)[];

/** Açılan bölümdeki kaç alan kullanılıyor (arama ve tür her zaman görünür). */
export const activeFilters = (filters: EntryFilters) => FILTER_KEYS.filter((key) => key !== "q" && key !== "type" && filters[key] !== undefined).length;

/** Bitiş, başlangıçtan önce kalırsa boşalır: sunucu öyle aralığı kabul etmez. */
export function withFilter(filters: EntryFilters, change: EntryFilters): EntryFilters {
    const next = { ...filters, ...change };
    return next.from !== undefined && next.to !== undefined && next.to < next.from ? { ...next, to: undefined } : next;
}

export const EXPORT_FORMATS = ["xlsx", "csv"] as const;
