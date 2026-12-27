import trAccounts from "@shared/messages/tr/accounts.json";
import trAuth from "@shared/messages/tr/auth.json";
import trBudgets from "@shared/messages/tr/budgets.json";
import trCommon from "@shared/messages/tr/common.json";
import trDashboard from "@shared/messages/tr/dashboard.json";
import trDemo from "@shared/messages/tr/demo.json";
import trPrivacy from "@shared/messages/tr/privacy.json";
import trTransactions from "@shared/messages/tr/transactions.json";
import enAccounts from "@shared/messages/en/accounts.json";
import enAuth from "@shared/messages/en/auth.json";
import enBudgets from "@shared/messages/en/budgets.json";
import enCommon from "@shared/messages/en/common.json";
import enDashboard from "@shared/messages/en/dashboard.json";
import enDemo from "@shared/messages/en/demo.json";
import enPrivacy from "@shared/messages/en/privacy.json";
import enTransactions from "@shared/messages/en/transactions.json";
import enMobile from "@/messages/en.json";
import trMobile from "@/messages/tr.json";

export type Locale = "tr" | "en";

/** Ortak metinler Next.js istemcisinin dil dosyalarından gelir; yalnızca telefona özel olanlar "mobile" altındadır. */
const tr = {
    accounts: trAccounts,
    auth: trAuth,
    budgets: trBudgets,
    common: trCommon,
    dashboard: trDashboard,
    demo: trDemo,
    mobile: trMobile,
    privacy: trPrivacy,
    transactions: trTransactions,
};

const en: typeof tr = {
    accounts: enAccounts,
    auth: enAuth,
    budgets: enBudgets,
    common: enCommon,
    dashboard: enDashboard,
    demo: enDemo,
    mobile: enMobile,
    privacy: enPrivacy,
    transactions: enTransactions,
};

export const MESSAGES: Record<Locale, typeof tr> = { tr, en };

declare module "use-intl" {
    interface AppConfig {
        Locale: Locale;
        Messages: typeof tr;
    }
}
