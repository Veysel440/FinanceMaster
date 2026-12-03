/** Tutarı kullanıcının para birimi ve diline göre biçimlendirir: 1.299,99 ₺ */
export function formatMoney(amount: number | string, currency = "TRY", locale = "tr"): string {
    const value = typeof amount === "string" ? Number(amount) : amount;
    return new Intl.NumberFormat(locale === "en" ? "en-US" : "tr-TR", {
        style: "currency",
        currency,
    }).format(Number.isFinite(value) ? value : 0);
}

/** "2026-12" → "Aralık 2026" */
export function formatMonth(month: string, locale = "tr"): string {
    const [y, m] = month.split("-").map(Number);
    if (!y || !m) return month;
    return new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", { month: "long", year: "numeric" })
        .format(new Date(y, m - 1, 1));
}

/** "2026-12-03" → "3 Ara 2026" */
export function formatDate(date: string, locale = "tr"): string {
    const d = new Date(date);
    if (Number.isNaN(d.getTime())) return date;
    return new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", { day: "numeric", month: "short", year: "numeric" })
        .format(d);
}

/** Yerel saat diliminde YYYY-MM-DD */
export function isoDate(d: Date): string {
    const pad = (n: number) => String(n).padStart(2, "0");
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}
