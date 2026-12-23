/**
 * Tutar hesabı kuruşla (tam sayı) yapılır; kayan nokta yalnızca ekrana
 * yazarken kullanılır. Desteklenen birimlerin (TRY, USD, EUR) hepsi iki hanelidir.
 */

/** Ondalık metin ("-1250.50") → kuruş; geçersizse null. */
export function parseMinor(text: string): number | null {
    const m = /^([-+]?)(\d+)(?:\.(\d{1,2}))?$/.exec(text.trim());
    if (!m) return null;
    const minor = Number(m[2]) * 100 + Number((m[3] ?? "").padEnd(2, "0"));
    return m[1] === "-" && minor > 0 ? -minor : minor;
}

/** API'den gelen tutar → kuruş. Grafik serileri sayı, diğer bütün tutarlar metin gelir. */
export function minorOf(value: string | number | null | undefined): number {
    if (typeof value === "number") return Math.round(value * 100);
    return value == null ? 0 : parseMinor(value) ?? 0;
}

export function sumMinor(values: (string | number | null | undefined)[]): number {
    return values.reduce<number>((sum, v) => sum + minorOf(v), 0);
}

/** Kuruş → formatMoney'in beklediği birim tutar. */
export const fromMinor = (minor: number): number => minor / 100;
