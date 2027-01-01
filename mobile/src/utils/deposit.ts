import { fromMinor, minorOf } from "@shared/utils/money.ts";
import type { Account, TermDeposit } from "@/api/types";
import { addDays } from "./format.ts";

export const CURRENCIES = ["TRY", "USD", "EUR"] as const satisfies TermDeposit["currency"][];

/** Süren hesapların para birimi başına anaparası ve beklenen net getirisi; birimler toplanmaz. */
export function depositTotals(open: Pick<TermDeposit, "currency" | "principal" | "net">[]) {
    return CURRENCIES.flatMap((currency) => {
        const items = open.filter((d) => d.currency === currency);
        const sum = (key: "principal" | "net") => fromMinor(items.reduce((total, d) => total + minorOf(d[key]), 0));
        return items.length === 0 ? [] : [{ currency, principal: sum("principal"), net: sum("net") }];
    });
}

/** Yenilenen hesap eskisinin vade günü açılır ve aynı süre kalır. */
export const renewedUntil = ({ matures_on, days }: Pick<TermDeposit, "matures_on" | "days">) => addDays(matures_on, days);

/** Paranın geçebileceği hesaplar: aynı birim, kart değil (DebtCash::accepts). `linked` arşivlenmiş olsa da kalır, yoksa düzeltme bağı koparır. */
export const depositAccounts = (accounts: Account[], currency: string, linked: number | null = null) =>
    accounts.filter((a) => a.id === linked || (a.currency === currency && a.type !== "credit_card" && !a.archived));

/** Kalan gün bundan çoksa vurgulanmaz (resources/views/deposits/partials/item.blade.php). */
export const SOON = 7;
