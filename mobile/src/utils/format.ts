import { minorOf } from "@shared/utils/money.ts";

type Locale = "tr" | "en";

const SYMBOLS: Record<Locale, Record<string, string>> = {
    tr: { TRY: "₺", USD: "$", EUR: "€" },
    en: { TRY: "TRY\u00a0", USD: "$", EUR: "€" },
};

const DECIMAL = { tr: ",", en: "." } as const;

const symbolOf = (currency: string, locale: Locale) => SYMBOLS[locale][currency] ?? `${currency}\u00a0`;

const wholeUnits = (minor: number, locale: Locale) => String(Math.trunc(minor / 100)).replace(/\B(?=(\d{3})+$)/g, locale === "tr" ? "." : ",");

/**
 * Tutarın mutlak değerini yazar: ₺1.299,99. Basamaklar tam sayı kuruştan dizilir; telefondaki
 * Intl.NumberFormat iki platformda aynı yeteneklere sahip değildir. Gizliyken ₺•••.
 */
export function formatMoney(amount: string | number, currency: string, locale: Locale, hidden = false): string {
    const minor = Math.abs(minorOf(amount));
    const digits = hidden ? "•••" : `${wholeUnits(minor, locale)}${DECIMAL[locale]}${String(minor % 100).padStart(2, "0")}`;
    return `${symbolOf(currency, locale)}${digits}`;
}

/** Grafik ekseni için kuruşsuz tutar: −₺5.000. */
export const formatWhole = (minor: number, currency: string, locale: Locale) => `${minor < 0 ? "−" : ""}${symbolOf(currency, locale)}${wholeUnits(Math.abs(minor), locale)}`;

/** Tutar alanının başlangıç metni: "1250.50" → "1250,50". */
export const amountText = (amount: string | null | undefined, locale: Locale) => (amount ?? "").replace(".", DECIMAL[locale]);

/** Yüzde metni: "12.50" → "12,5", "10.00" → "10". */
export const percentText = (percent: string, locale: Locale) => amountText(percent.replace(/\.0+$|(\.\d*[1-9])0+$/, "$1"), locale);

/** Toplamdaki pay, yüzde olarak: 10'un altında bir ondalık basamakla ("4,2"). */
export function shareText(minor: number, totalMinor: number, locale: Locale): string {
    if (totalMinor <= 0) return "0";
    const tenths = Math.round((minor * 1000) / totalMinor);
    if (tenths >= 100) return String(Math.round(tenths / 10));
    return tenths % 10 === 0 ? String(tenths / 10) : `${Math.trunc(tenths / 10)}${DECIMAL[locale]}${tenths % 10}`;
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

/** "2026-12-31" + 1 → "2027-01-01" */
export function addDays(day: string, n: number): string {
    const date = dayToDate(day);
    date.setDate(date.getDate() + n);
    return isoDate(date);
}

const dateText = (day: string, locale: Locale, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", options).format(dayToDate(day));

/** "2026-12-03" → "3 Ara 2026" */
export const formatDate = (day: string, locale: Locale) => dateText(day, locale, { day: "numeric", month: "short", year: "numeric" });

/** "2026-12-03" → "3 Aralık" */
export const formatDay = (day: string, locale: Locale) => dateText(day, locale, { day: "numeric", month: "long" });

/** "2026-12-03" → "3 Ara" */
export const formatShortDay = (day: string, locale: Locale) => dateText(day, locale, { day: "numeric", month: "short" });

/** "2026-12-03" → "3 Aralık Perşembe" */
export const formatWeekday = (day: string, locale: Locale) => dateText(day, locale, { weekday: "long", day: "numeric", month: "long" });

/** "2026-12" ya da "2026-12-03" → "Aralık 2026" */
export const formatMonth = (month: string, locale: Locale) => dateText(`${month.slice(0, 7)}-01`, locale, { month: "long", year: "numeric" });

/** "2026-12" → "Aralık" */
export const formatMonthName = (month: string, locale: Locale) => dateText(`${month.slice(0, 7)}-01`, locale, { month: "long" });

/** "2026-12" → "Ara" */
export const formatShortMonth = (month: string, locale: Locale) => dateText(`${month.slice(0, 7)}-01`, locale, { month: "short" });

/** Pazartesiden pazara kısa gün adları. */
export const weekdayNames = (locale: Locale) => Array.from({ length: 7 }, (_, i) => dateText(`2024-01-0${i + 1}`, locale, { weekday: "short" }));

/** Sunucunun verdiği an: bugünse "14:05", değilse "3 Ara 14:05". */
export function formatTime(iso: string, locale: Locale, now = new Date()): string {
    const at = new Date(iso);
    const clock = `${String(at.getHours()).padStart(2, "0")}:${String(at.getMinutes()).padStart(2, "0")}`;
    return isoDate(at) === isoDate(now) ? clock : `${formatShortDay(isoDate(at), locale)} ${clock}`;
}
