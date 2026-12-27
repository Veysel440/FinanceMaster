/** Formda sunulan taksit sayıları. */
export const INSTALLMENT_COUNTS = [2, 3, 4, 5, 6, 8, 9, 10, 12, 15, 18, 24, 36];

/** Arka uçla aynı bölüşüm: bölünemeyen kuruşlar ilk taksite. */
export function splitInstallments(totalMinor: number, count: number) {
    const base = Math.floor(totalMinor / count);
    return { first: base + (totalMinor - base * count), rest: base };
}
