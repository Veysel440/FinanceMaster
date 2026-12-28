import type { Account, RecurringRule } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";

/** Senaryoda seçilebilen düzenli işlemler: süren ve hesabı açık olanlar, geliri önce, tutarı büyükten küçüğe. */
export function useRuleOptions() {
    const { money } = useFormat();
    return (rules: RecurringRule[], accounts: Account[], currency: string, keep: number | null = null) =>
        rules
            .filter((r) => r.id === keep || (r.currency === currency && !r.paused && r.next_run_on !== null && accounts.some((a) => a.id === r.account_id)))
            .sort((a, b) => Number(b.type === "income") - Number(a.type === "income") || Number(b.amount) - Number(a.amount))
            .map((r) => ({ value: r.id, label: r.description || r.category, detail: money(r.amount, r.currency), type: r.type }));
}
