import { fromMinor } from "@shared/utils/money.ts";
import type { MarketRate, MarketSymbol } from "@/api/types";
import { formatMoney } from "./format.ts";

type Locale = "tr" | "en";

/** Varlığın ölçüldüğü birim. Sunucuya yeni varlık eklenirse tip denetimi burada durur. */
const UNITS: Record<MarketSymbol, "gram" | "piece" | "currency"> = {
    gold: "gram", quarter: "piece", half: "piece", full: "piece", republic: "piece", gold_22: "gram", silver: "gram",
    usd: "currency", eur: "currency", gbp: "currency", chf: "currency", rub: "currency", kwd: "currency", sar: "currency", aud: "currency", cad: "currency",
};

export const SYMBOLS = Object.keys(UNITS) as MarketSymbol[];

export const unitOf = (symbol: MarketSymbol) => UNITS[symbol];

/** Miktar: "1250.5" → "1.250,5". */
export function decimalText(value: string, locale: Locale): string {
    const [whole, fraction = ""] = value.split(".");
    const [point, comma] = locale === "tr" ? [",", "."] : [".", ","];
    const rest = fraction.replace(/0+$/, "");
    return whole.replace(/\B(?=(\d{3})+$)/g, comma) + (rest && point + rest);
}

/** Dört ondalıklı TL birim fiyatı → "₺51,32"; 1 TL'nin altında dört basamak: "₺0,0338". */
export function formatPrice(price: string, locale: Locale): string {
    const [whole, fraction = ""] = price.split(".");
    const scaled = Number(whole + fraction.slice(0, 4).padEnd(4, "0"));
    if (scaled < 10_000) return formatMoney(fromMinor(Math.trunc(scaled / 100)), "TRY", locale) + String(scaled % 100).padStart(2, "0");
    return formatMoney(fromMinor(Math.round(scaled / 100)), "TRY", locale);
}

/**
 * Yazılan miktar ya da birim fiyat → API'nin beklediği metin. Tutardan (normalizeAmountInput) farkı: ikiden çok
 * ondalık olabilir, bu yüzden "1,234" dile göre okunur (Türkçede bir tam 234, İngilizcede 1234). Sunucudaki
 * DecimalInput ile aynı kural ("₺", "gr" gibi ekler dışında); çözülemeyen metin olduğu gibi gider ve sunucu reddeder.
 */
export function decimalInput(text: string, locale: Locale): string {
    const clean = text.replace(/\s/g, "");
    if (!/^[\d.,]+$/.test(clean)) return clean;
    const dots = clean.split(".").length - 1;
    const commas = clean.split(",").length - 1;
    if (dots + commas === 0) return clean;

    let point: string;
    if (dots > 0 && commas > 0) point = clean.lastIndexOf(".") > clean.lastIndexOf(",") ? "." : ",";
    else if (dots + commas > 1) point = dots > 0 ? "," : "."; // Yinelenen ayraç binliktir.
    else {
        const used = dots > 0 ? "." : ",";
        const thousands = used === (locale === "tr" ? "." : ",") && /^[1-9]\d{0,2}[.,]\d{3}$/.test(clean);
        point = thousands ? (used === "." ? "," : ".") : used;
    }

    const at = clean.indexOf(point);
    const whole = at < 0 ? clean : clean.slice(0, at);
    const fraction = at < 0 ? "" : clean.slice(at + 1);
    const group = point === "." ? "," : ".";
    if (/[.,]/.test(fraction) || (whole.includes(group) && !/^\d{1,3}(?:[.,]\d{3})+$/.test(whole))) return clean;
    const units = whole.replaceAll(group, "");
    return units === "" && fraction === "" ? clean : (units || "0") + (fraction && `.${fraction}`);
}

/** Kurlar sayfasının bölümleri; boş olan yok. */
export function rateGroups(rates: MarketRate[]) {
    const isCurrency = (r: MarketRate) => UNITS[r.symbol] === "currency";
    return [
        { group: "metals" as const, items: rates.filter((r) => !isCurrency(r)) },
        { group: "currencies" as const, items: rates.filter(isCurrency) },
    ].filter((g) => g.items.length > 0);
}

/** Kaynak başına en son fiyat saati. */
export function rateSources(rates: MarketRate[]) {
    const latest = new Map<MarketRate["source"], string>();
    for (const { source, quoted_at } of rates) {
        const known = latest.get(source);
        if (known === undefined || Date.parse(quoted_at) > Date.parse(known)) latest.set(source, quoted_at);
    }
    return [...latest].map(([source, at]) => ({ source, at }));
}
