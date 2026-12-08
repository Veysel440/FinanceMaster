/**
 * Kullanıcının yazdığı tutarı API'nin beklediği ondalık metne çevirir
 * ("1.234,56" → "1234.56"). Arka uçtaki ekstre ayrıştırıcısıyla aynı kural:
 * - virgül varsa ondalıktır, noktalar binlik ayracıdır;
 * - yalnızca nokta varsa ve her noktadan sonra tam üç basamak geliyorsa
 *   ("1.234", "12.345.678") binliktir; aksi hâlde nokta ondalıktır.
 * Boşluklar (binlik olarak "1 234,56") atılır. Biçim doğrulaması burada
 * yapılmaz: geçersiz metin olduğu gibi gider ve sunucu reddeder.
 */
export function normalizeAmountInput(text: string): string {
    const value = text.trim().replace(/[\s ]/g, "");
    if (value.includes(",")) {
        // Birden çok virgül ("1,234,56") anlamsız: dokunmadan sunucuya bırakılır.
        if ((value.match(/,/g) ?? []).length > 1) return value;
        return value.replace(/\./g, "").replace(",", ".");
    }
    if (/^[-+]?\d{1,3}(\.\d{3})+$/.test(value)) return value.replace(/\./g, "");
    return value;
}
