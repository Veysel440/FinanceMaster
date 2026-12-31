import { minorOf } from "@shared/utils/money.ts";

type Entry = { id: number; date: string };

/** Günün neti, para birimi başına (kuruş); birimler toplanmaz. Ters kayıt eksi giderdir, geliri artırır. */
export function dayNet(entries: { type: string; amount: string; currency: string }[]): [currency: string, minor: number][] {
    const net = new Map<string, number>();
    for (const e of entries) net.set(e.currency, (net.get(e.currency) ?? 0) + (e.type === "income" ? 1 : -1) * minorOf(e.amount));
    return [...net].sort(([a], [b]) => a.localeCompare(b));
}

/**
 * Sayfalar hâlinde gelen kayıtları günlere böler; sunucunun sırası korunur. Sayfalar
 * arasında yeni kayıt eklenirse aynı satır iki sayfada gelebilir: bir kez gösterilir.
 */
export function byDay<T extends Entry>(entries: T[]): { day: string; data: T[] }[] {
    const seen = new Set<number>();
    const sections: { day: string; data: T[] }[] = [];
    for (const entry of entries) {
        if (seen.has(entry.id)) continue;
        seen.add(entry.id);
        const day = entry.date.slice(0, 10);
        const last = sections.at(-1);
        if (last?.day === day) last.data.push(entry);
        else sections.push({ day, data: [entry] });
    }
    return sections;
}
