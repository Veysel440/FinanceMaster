import { isMoneyHidden, maskParts } from "./privacy";

/**
 * Tutarı kullanıcının para birimi ve diline göre biçimlendirir: 1.299,99 ₺.
 * Gizlilik modunda rakamlar "•••" olur: ₺•••
 */
export function formatMoney(amount: number | string, currency = "TRY", locale = "tr"): string {
    const value = typeof amount === "string" ? Number(amount) : amount;
    const format = new Intl.NumberFormat(locale === "en" ? "en-US" : "tr-TR", { style: "currency", currency });
    const safe = Number.isFinite(value) ? value : 0;
    return isMoneyHidden() ? maskParts(format.formatToParts(safe)) : format.format(safe);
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

/** İki günün aralığı: "1–22 Aralık", "15 Aralık – 14 Ocak" */
export function formatDayRange(start: string, end: string, locale = "tr"): string {
    return new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", { day: "numeric", month: "long" })
        .formatRange(new Date(`${start}T00:00:00`), new Date(`${end}T00:00:00`));
}

/** ISO zaman → "12 Aralık 2026 14:30" (kullanıcının saat diliminde) */
export function formatDateTime(iso: string, locale = "tr"): string {
    const d = new Date(iso);
    if (Number.isNaN(d.getTime())) return iso;
    return new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", { dateStyle: "long", timeStyle: "short" }).format(d);
}

/** Yerel saat diliminde YYYY-MM-DD */
export function isoDate(d: Date): string {
    const pad = (n: number) => String(n).padStart(2, "0");
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

/**
 * Türkçe yüzde iyelik eki: %20'si, %65'i, %100'ü. Ek, sayının okunuşundaki
 * son sözcüğe göre seçilir (yirmi → -si, altmış beş → -i, yüz → -ü).
 */
export function trPercentPossessive(n: number): string {
    const v = Math.abs(Math.trunc(n));
    const ones = ["ı", "i", "si", "ü", "ü", "i", "sı", "si", "i", "u"]; // sıfır, bir, iki … dokuz
    const tens = ["", "u", "si", "u", "ı", "si", "ı", "i", "i", "ı"]; // on, yirmi … doksan
    let suffix: string;
    if (v === 0) suffix = ones[0];
    else if (v % 10 !== 0) suffix = ones[v % 10];
    else if (v % 100 !== 0) suffix = tens[(v / 10) % 10];
    else if (v % 1000 !== 0) suffix = "ü"; // yüz
    else suffix = "i"; // bin
    return `%${v}'${suffix}`;
}
