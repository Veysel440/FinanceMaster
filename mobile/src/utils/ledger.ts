type Entry = { id: number; date: string };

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
