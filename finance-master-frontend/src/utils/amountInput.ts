/** Üçlü gruplanmış sayı. Tek virgül ("1,234") bilerek yok: Türkçede ondalıktır, sunucu üç ondalığı reddeder. */
const GROUPED = /^[-+]?\d{1,3}(?:(?:\.\d{3})+|(?:,\d{3}){2,})$/;
/** Ondalık ayracı da olan sayının tam kısmı: "1.234" ya da "1,234". */
const GROUPED_WHOLE = /^[-+]?\d{1,3}(?:(?:\.\d{3})+|(?:,\d{3})+)$/;

/**
 * Tutar alanının `pattern` değeri: düz yazım ya da anlamı açık binlik yazım. "1.234" ve "1,234" iki anlamlı
 * olduğu için alan bunları kabul etmez.
 */
export const AMOUNT_PATTERN = String.raw`\d+([.,]\d{1,2})?|\d{1,3}((,\d{3})+\.\d{1,2}|(\.\d{3})+,\d{1,2}|(,\d{3}){2,}|(\.\d{3}){2,})`;

/**
 * Kullanıcının yazdığı tutarı API'nin beklediği ondalık metne çevirir; kural dilden bağımsızdır:
 * - virgül de nokta da varsa en sağdaki ondalık, öteki binliktir ("1.234,56" ve "1,234.56" → "1234.56");
 * - tek virgül ondalıktır ("45,90" → "45.90");
 * - yalnızca nokta varsa ve her noktadan sonra tam üç basamak geliyorsa ("1.234", "12.345.678") binliktir,
 *   aksi hâlde nokta ondalıktır; yinelenen virgül de üçlü gruplarda binliktir ("1,234,567").
 * Boşluklar (binlik olarak "1 234,56") atılır. Grupları tutmayan ya da geçersiz metin düzeltilmez, olduğu gibi
 * gider ve sunucu reddeder. Sunucudaki AmountInput'tan tek farkı "1,234": orada 1234'tür, burada reddedilir.
 */
export function normalizeAmountInput(text: string): string {
    const value = text.trim().replace(/\s/g, "");
    if (value.includes(",") && value.includes(".")) {
        const point = Math.max(value.lastIndexOf(","), value.lastIndexOf("."));
        const whole = value.slice(0, point);
        return GROUPED_WHOLE.test(whole) ? `${whole.replace(/[.,]/g, "")}.${value.slice(point + 1)}` : value;
    }
    if (GROUPED.test(value)) return value.replace(/[.,]/g, "");
    return value.split(",").length === 2 ? value.replace(",", ".") : value;
}
