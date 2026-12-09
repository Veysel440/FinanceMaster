import trAccounts from "@/messages/tr/accounts.json";
import trAuth from "@/messages/tr/auth.json";
import trBudgets from "@/messages/tr/budgets.json";
import trCalendar from "@/messages/tr/calendar.json";
import trCards from "@/messages/tr/cards.json";
import trCashflow from "@/messages/tr/cashflow.json";
import trCategories from "@/messages/tr/categories.json";
import trCommon from "@/messages/tr/common.json";
import trDataRights from "@/messages/tr/dataRights.json";
import trDashboard from "@/messages/tr/dashboard.json";
import trDemo from "@/messages/tr/demo.json";
import trGoals from "@/messages/tr/goals.json";
import trImport from "@/messages/tr/import.json";
import trInflation from "@/messages/tr/inflation.json";
import trNotifications from "@/messages/tr/notifications.json";
import trOnboarding from "@/messages/tr/onboarding.json";
import trPrivacy from "@/messages/tr/privacy.json";
import trProfile from "@/messages/tr/profile.json";
import trRecurring from "@/messages/tr/recurring.json";
import trRules from "@/messages/tr/rules.json";
import trReports from "@/messages/tr/reports.json";
import trSettings from "@/messages/tr/settings.json";
import trSms from "@/messages/tr/sms.json";
import trTransactions from "@/messages/tr/transactions.json";

import enAccounts from "@/messages/en/accounts.json";
import enAuth from "@/messages/en/auth.json";
import enBudgets from "@/messages/en/budgets.json";
import enCalendar from "@/messages/en/calendar.json";
import enCards from "@/messages/en/cards.json";
import enCashflow from "@/messages/en/cashflow.json";
import enCategories from "@/messages/en/categories.json";
import enCommon from "@/messages/en/common.json";
import enDataRights from "@/messages/en/dataRights.json";
import enDashboard from "@/messages/en/dashboard.json";
import enDemo from "@/messages/en/demo.json";
import enGoals from "@/messages/en/goals.json";
import enImport from "@/messages/en/import.json";
import enInflation from "@/messages/en/inflation.json";
import enNotifications from "@/messages/en/notifications.json";
import enOnboarding from "@/messages/en/onboarding.json";
import enPrivacy from "@/messages/en/privacy.json";
import enProfile from "@/messages/en/profile.json";
import enRecurring from "@/messages/en/recurring.json";
import enRules from "@/messages/en/rules.json";
import enReports from "@/messages/en/reports.json";
import enSettings from "@/messages/en/settings.json";
import enSms from "@/messages/en/sms.json";
import enTransactions from "@/messages/en/transactions.json";

export const LOCALES = ["tr", "en"] as const;
export type Locale = (typeof LOCALES)[number];

/**
 * Arayüz metinleri ad alanlarına bölünür (her sayfa kendi dosyasında).
 * Türkçe kaynak dildir; anahtarların tipi ondan türetilir ve İngilizce
 * dosyaların aynı anahtarlara sahip olduğunu `npm run i18n:check` denetler.
 */
const tr = {
    common: trCommon,
    auth: trAuth,
    dashboard: trDashboard,
    transactions: trTransactions,
    accounts: trAccounts,
    budgets: trBudgets,
    goals: trGoals,
    reports: trReports,
    categories: trCategories,
    notifications: trNotifications,
    profile: trProfile,
    settings: trSettings,
    onboarding: trOnboarding,
    recurring: trRecurring,
    import: trImport,
    inflation: trInflation,
    sms: trSms,
    calendar: trCalendar,
    cards: trCards,
    rules: trRules,
    cashflow: trCashflow,
    demo: trDemo,
    dataRights: trDataRights,
    privacy: trPrivacy,
};

export type Messages = typeof tr;

const en: Messages = {
    common: enCommon,
    auth: enAuth,
    dashboard: enDashboard,
    transactions: enTransactions,
    accounts: enAccounts,
    budgets: enBudgets,
    goals: enGoals,
    reports: enReports,
    categories: enCategories,
    notifications: enNotifications,
    profile: enProfile,
    settings: enSettings,
    onboarding: enOnboarding,
    recurring: enRecurring,
    import: enImport,
    inflation: enInflation,
    sms: enSms,
    calendar: enCalendar,
    cards: enCards,
    rules: enRules,
    cashflow: enCashflow,
    demo: enDemo,
    dataRights: enDataRights,
    privacy: enPrivacy,
} as Messages;

export const MESSAGES: Record<Locale, Messages> = { tr, en };

export function isLocale(v: unknown): v is Locale {
    return v === "tr" || v === "en";
}
