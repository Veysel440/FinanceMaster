import type { StockDay, StockMath } from "@/api/types";
import { amountText } from "./format.ts";

type Locale = "tr" | "en";
type FieldType = "money" | "price" | "lots" | "percent";

/** Hesaplayıcı → alan → [tür, zorunlu mu]. Web formuyla aynı sıra (StockMathRequest::FIELDS). */
export const CALCULATORS = {
    kaldirac: { own: ["money", true], credit: ["money", true], margin: ["percent", false] },
    "zarar-durdur": { entry: ["price", true], stop: ["price", true], goal: ["price", false], quantity: ["lots", true] },
    oranlar: { price: ["price", true], earnings: ["price", false], book: ["price", false], dividend: ["price", false] },
    "bedelli-bedelsiz": { lots: ["lots", true], last: ["price", true], bonus: ["percent", false], rights: ["percent", false], rights_price: ["price", false] },
} as const satisfies Record<StockMath["kind"], Record<string, readonly [FieldType, boolean]>>;

export const DAY_KINDS = ["stock_ipo", "stock_dividend", "stock_report"] as const satisfies StockDay["kind"][];

/** "-60.0" → "−%60,0" / "−60.0%"; `signed` verilirse artı da yazılır. */
export function percentOf(value: string, locale: Locale, signed = false): string {
    const number = amountText(value.replace("-", ""), locale);
    const sign = value.startsWith("-") ? "−" : signed && Number(value) > 0 ? "+" : "";
    return sign + (locale === "tr" ? `%${number}` : `${number}%`);
}

/** Yaklaşanlar yakından uzağa, geçenler yeniden eskiye. */
export function splitDays<T extends Pick<StockDay, "on_date">>(days: T[], today: string): { next: T[]; past: T[] } {
    return { next: days.filter((d) => d.on_date >= today), past: days.filter((d) => d.on_date < today).reverse() };
}
