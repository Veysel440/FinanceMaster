import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { minorOf } from "@shared/utils/money.ts";
import type { Movement } from "@/api/types";

/** İşaretlenen ("bankada yok") hareketlerin toplamı, kuruş. Listeden kalkan hareketin işareti sayılmaz. */
export const markedMinor = (movements: Movement[], marked: ReadonlySet<string>) =>
    movements.reduce((sum, m) => (marked.has(m.key) ? sum + minorOf(m.amount) : sum), 0);

/**
 * Yazılan bakiye → sunucunun işaretli tutarı. Telefonun sayı klavyesinde eksi yoktur: kartta borç artı yazılır
 * ama eksi gider; `opposite`, hesap eksideyse ya da kartta fazla para varsa işareti çevirir (StartReconciliationForm).
 */
export function signedBalance(text: string, card: boolean, opposite: boolean): string {
    const amount = normalizeAmountInput(text);
    return card !== opposite ? `-${amount}` : amount;
}
