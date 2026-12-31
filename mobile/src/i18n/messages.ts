import trAccounts from "@shared/messages/tr/accounts.json";
import trAuth from "@shared/messages/tr/auth.json";
import trBudgets from "@shared/messages/tr/budgets.json";
import trCalendar from "@shared/messages/tr/calendar.json";
import trCards from "@shared/messages/tr/cards.json";
import trCashflow from "@shared/messages/tr/cashflow.json";
import trCommon from "@shared/messages/tr/common.json";
import trDashboard from "@shared/messages/tr/dashboard.json";
import trDataRights from "@shared/messages/tr/dataRights.json";
import trDemo from "@shared/messages/tr/demo.json";
import trGoals from "@shared/messages/tr/goals.json";
import trImport from "@shared/messages/tr/import.json";
import trInflation from "@shared/messages/tr/inflation.json";
import trNotifications from "@shared/messages/tr/notifications.json";
import trOnboarding from "@shared/messages/tr/onboarding.json";
import trPrivacy from "@shared/messages/tr/privacy.json";
import trRecurring from "@shared/messages/tr/recurring.json";
import trReports from "@shared/messages/tr/reports.json";
import trTransactions from "@shared/messages/tr/transactions.json";
import enAccounts from "@shared/messages/en/accounts.json";
import enAuth from "@shared/messages/en/auth.json";
import enBudgets from "@shared/messages/en/budgets.json";
import enCalendar from "@shared/messages/en/calendar.json";
import enCards from "@shared/messages/en/cards.json";
import enCashflow from "@shared/messages/en/cashflow.json";
import enCommon from "@shared/messages/en/common.json";
import enDashboard from "@shared/messages/en/dashboard.json";
import enDataRights from "@shared/messages/en/dataRights.json";
import enDemo from "@shared/messages/en/demo.json";
import enGoals from "@shared/messages/en/goals.json";
import enImport from "@shared/messages/en/import.json";
import enInflation from "@shared/messages/en/inflation.json";
import enNotifications from "@shared/messages/en/notifications.json";
import enOnboarding from "@shared/messages/en/onboarding.json";
import enPrivacy from "@shared/messages/en/privacy.json";
import enRecurring from "@shared/messages/en/recurring.json";
import enReports from "@shared/messages/en/reports.json";
import enTransactions from "@shared/messages/en/transactions.json";
import enMobile from "@/messages/en.json";
import enServer from "@/messages/server.en.json";
import trServer from "@/messages/server.tr.json";
import trMobile from "@/messages/tr.json";

export type Locale = "tr" | "en";

/**
 * Ortak metinler Next.js istemcisinin dil dosyalarından gelir; orada olmayan bölümlerinki
 * `php artisan mobile:texts` ile web arayüzünden üretilir (server.*.json); yalnızca telefona özel olanlar "mobile" altındadır.
 */
const tr = {
    ...trServer,
    accounts: trAccounts,
    auth: trAuth,
    budgets: trBudgets,
    calendar: trCalendar,
    cards: trCards,
    cashflow: trCashflow,
    common: trCommon,
    dashboard: trDashboard,
    dataRights: trDataRights,
    demo: trDemo,
    goals: trGoals,
    import: trImport,
    inflation: trInflation,
    mobile: trMobile,
    notifications: trNotifications,
    onboarding: trOnboarding,
    privacy: trPrivacy,
    recurring: trRecurring,
    reports: trReports,
    transactions: trTransactions,
};

const en: typeof tr = {
    ...enServer,
    accounts: enAccounts,
    auth: enAuth,
    budgets: enBudgets,
    calendar: enCalendar,
    cards: enCards,
    cashflow: enCashflow,
    common: enCommon,
    dashboard: enDashboard,
    dataRights: enDataRights,
    demo: enDemo,
    goals: enGoals,
    import: enImport,
    inflation: enInflation,
    mobile: enMobile,
    notifications: enNotifications,
    onboarding: enOnboarding,
    privacy: enPrivacy,
    recurring: enRecurring,
    reports: enReports,
    transactions: enTransactions,
};

export const MESSAGES: Record<Locale, typeof tr> = { tr, en };

declare module "use-intl" {
    interface AppConfig {
        Locale: Locale;
        Messages: typeof tr;
    }
}
