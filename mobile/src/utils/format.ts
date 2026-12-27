import { minorOf } from "@shared/utils/money.ts";

type Locale = "tr" | "en";

const SYMBOLS: Record<Locale, Record<string, string>> = {
    tr: { TRY: "₺", USD: "$", EUR: "€" },
    en: { TRY: "TRY\u00a0", USD: "$", EUR: "€" },
};

/**
 * Tutarın mutlak değerini yazar: ₺1.299,99. Basamaklar tam sayı kuruştan dizilir; telefondaki
 * Intl.NumberFormat iki platformda aynı yeteneklere sahip değildir. Gizliyken ₺•••.
 */
export function formatMoney(amount: string | number, currency: string, locale: Locale, hidden = false): string {
    const minor = Math.abs(minorOf(amount));
    const [group, decimal] = locale === "tr" ? [".", ","] : [",", "."];
    const whole = String(Math.trunc(minor / 100)).replace(/\B(?=(\d{3})+$)/g, group);
    const digits = hidden ? "•••" : `${whole}${decimal}${String(minor % 100).padStart(2, "0")}`;
    return `${SYMBOLS[locale][currency] ?? `${currency}\u00a0`}${digits}`;
}

/** "2026-12-03…" → o günün yerel öğlesi; saat dilimi günü kaydırmaz. */
export function dayToDate(day: string): Date {
    const [y, m, d] = day.slice(0, 10).split("-").map(Number);
    return new Date(y, m - 1, d, 12);
}

/** Yerel saat diliminde YYYY-MM-DD */
export function isoDate(date: Date): string {
    const pad = (n: number) => String(n).padStart(2, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

const dateText = (day: string, locale: Locale, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", options).format(dayToDate(day));

/** "2026-12-03" → "3 Ara 2026" */
export const formatDate = (day: string, locale: Locale) => dateText(day, locale, { day: "numeric", month: "short", year: "numeric" });

/** "2026-12-03" → "3 Aralık" */
export const formatDay = (day: string, locale: Locale) => dateText(day, locale, { day: "numeric", month: "long" });

/** "2026-12-03" → "Aralık 2026" */
export const formatMonth = (day: string, locale: Locale) => dateText(day, locale, { month: "long", year: "numeric" });
