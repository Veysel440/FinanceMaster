import { privateText } from "@shared/utils/privateText.ts";
import type { Account, RecurringRule } from "@/api/types";

/** Gelir gününün kaynakları; sunucudaki SpendingPlanSetting::SOURCES ile aynı. */
export const PLAN_SOURCES = ["auto", "date", "rule", "period"] as const;

/** Plan en çok bu kadar gün sürer (SpendingPlanSetting::MAX_DAYS). */
export const MAX_PLAN_DAYS = 92;

/** Plana ve fona seçilebilen hesaplar: aynı birimde ve kart olmayan. Kart limiti para değildir. */
export const planAccounts = (accounts: Account[], currency: string) => accounts.filter((a) => a.currency === currency && a.type !== "credit_card" && !a.archived);

/** Gelir günü alınabilen düzenli gelirler: süren, haftalık ya da aylık, hesabı açık; büyükten küçüğe (NextIncome::incomeRules). */
export const incomeRules = (rules: RecurringRule[], accounts: Account[], currency: string) =>
    rules
        .filter((r) => r.type === "income" && r.currency === currency && (r.frequency === "weekly" || r.frequency === "monthly") && !r.paused && r.next_run_on !== null && accounts.some((a) => a.id === r.account_id && !a.archived))
        .sort((a, b) => Number(b.amount) - Number(a.amount) || a.id - b.id);

/** Sağlık bileşeninin düzeltileceği ekran; web'deki FinancialHealthController::LINKS ile aynı sayfalar. */
export const HEALTH_SCREENS = {
    cash_flow: "/nakit-akisi",
    debt_load: "/borclar",
    emergency_fund: "/acil-fon",
    savings_rate: "/harcama-plani",
    budget_discipline: "/butceler",
    payment_regularity: "/takvim",
} as const;

export type HealthKey = keyof typeof HEALTH_SCREENS;

/** İçgörü konuları; sunucudaki InsightType::GROUPS ile aynı. */
export const INSIGHT_GROUPS = ["spending", "income", "payments", "planning", "subscriptions", "savings"] as const;

/** Para tutarı olan sağlık ayrıntıları; diğerleri sayı ya da yüzdedir (FinancialHealthResource::AMOUNTS). */
export const HEALTH_AMOUNTS = ["income", "out", "payments", "fund", "left"];

/** İçgörü metni. Gizlilik modunda tutarla birlikte yüzde de gizlenir: web'deki InsightText ile aynı. */
export const insightText = (text: string, hidden: boolean) => (hidden ? privateText(text, true).replace(/%\p{Nd}+|\p{Nd}+%/gu, (m) => (m.startsWith("%") ? "%•••" : "•••%")) : text);
