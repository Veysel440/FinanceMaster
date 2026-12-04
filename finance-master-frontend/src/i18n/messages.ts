import trAccounts from "@/messages/tr/accounts.json";
import trAuth from "@/messages/tr/auth.json";
import trBudgets from "@/messages/tr/budgets.json";
import trCategories from "@/messages/tr/categories.json";
import trCommon from "@/messages/tr/common.json";
import trDashboard from "@/messages/tr/dashboard.json";
import trGoals from "@/messages/tr/goals.json";
import trNotifications from "@/messages/tr/notifications.json";
import trOnboarding from "@/messages/tr/onboarding.json";
import trProfile from "@/messages/tr/profile.json";
import trReports from "@/messages/tr/reports.json";
import trSettings from "@/messages/tr/settings.json";
import trTransactions from "@/messages/tr/transactions.json";

import enAccounts from "@/messages/en/accounts.json";
import enAuth from "@/messages/en/auth.json";
import enBudgets from "@/messages/en/budgets.json";
import enCategories from "@/messages/en/categories.json";
import enCommon from "@/messages/en/common.json";
import enDashboard from "@/messages/en/dashboard.json";
import enGoals from "@/messages/en/goals.json";
import enNotifications from "@/messages/en/notifications.json";
import enOnboarding from "@/messages/en/onboarding.json";
import enProfile from "@/messages/en/profile.json";
import enReports from "@/messages/en/reports.json";
import enSettings from "@/messages/en/settings.json";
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
} as Messages;

export const MESSAGES: Record<Locale, Messages> = { tr, en };

export function isLocale(v: unknown): v is Locale {
    return v === "tr" || v === "en";
}
