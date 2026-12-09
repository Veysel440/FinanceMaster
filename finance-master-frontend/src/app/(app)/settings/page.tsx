"use client";

import React, { useState } from "react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage } from "@/api/axios";
import { applyTheme, savedTheme } from "@/components/ThemeSwitch";
import { Button, PageHeader, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";

type Theme = "light" | "dark" | "system";

/** API'nin kabul ettiği seçenekler (PaymentReminders::DAY_CHOICES); 0 kapalı. */
const REMINDER_DAYS = [0, 1, 2, 3, 5, 7] as const;

export default function Settings() {
    const t = useTranslations("settings");
    const { user, refreshUser } = useAuth();
    // Sayfa yalnız oturum doğrulandıktan sonra bağlanır; başlangıç değerleri kullanıcıdan alınır.
    const [currency, setCurrency] = useState<string>(user?.currency ?? "TRY");
    const [locale, setLocale] = useState<string>(user?.locale ?? "tr");
    const [reminderDays, setReminderDays] = useState<number>(user?.payment_reminder_days ?? 3);
    const [spendingAlerts, setSpendingAlerts] = useState<boolean>(user?.spending_alerts ?? true);
    const [recurringSuggestions, setRecurringSuggestions] = useState<boolean>(user?.recurring_suggestions ?? true);
    const [inflationNotifications, setInflationNotifications] = useState<boolean>(user?.inflation_notifications ?? true);
    const [theme, setTheme] = useState<Theme>(savedTheme);
    const [saving, setSaving] = useState(false);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.put("/settings", { currency, locale, payment_reminder_days: reminderDays, spending_alerts: spendingAlerts, recurring_suggestions: recurringSuggestions, inflation_notifications: inflationNotifications });
            await refreshUser();
            applyTheme(theme);
            toast.success(t("saved"));
        } catch (err) {
            toast.error(errorMessage(err, t("saveFailed")));
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="settle max-w-xl">
            <PageHeader title={t("header.title")} note={t("header.note")} />
            <form onSubmit={handleSubmit} className="space-y-5">
                <label className={labelClass}>{t("currency.label")}
                    <select value={currency} onChange={(e) => setCurrency(e.target.value)} className={fieldClass}>
                        <option value="TRY">{t("currency.TRY")}</option>
                        <option value="USD">{t("currency.USD")}</option>
                        <option value="EUR">{t("currency.EUR")}</option>
                    </select>
                </label>
                <label className={labelClass}>{t("locale.label")}
                    <select value={locale} onChange={(e) => setLocale(e.target.value)} className={fieldClass}>
                        <option value="tr">{t("locale.tr")}</option>
                        <option value="en">{t("locale.en")}</option>
                    </select>
                </label>
                <label className={labelClass}>{t("reminder.label")}
                    <select value={reminderDays} onChange={(e) => setReminderDays(Number(e.target.value))} className={fieldClass}>
                        {REMINDER_DAYS.map((d) => (
                            <option key={d} value={d}>{d === 0 ? t("reminder.off") : t("reminder.days", { count: d })}</option>
                        ))}
                    </select>
                    <span className="mt-1 block text-xs font-normal text-ink-3">{t("reminder.note")}</span>
                </label>
                <label className="flex items-start gap-2.5 text-sm text-ink">
                    <input type="checkbox" checked={spendingAlerts} onChange={(e) => setSpendingAlerts(e.target.checked)} className="mt-0.5 accent-[var(--color-accent)]" />
                    <span>
                        <span className="block font-semibold">{t("spending.label")}</span>
                        <span className="block text-xs text-ink-3">{t("spending.note")}</span>
                    </span>
                </label>
                <label className="flex items-start gap-2.5 text-sm text-ink">
                    <input type="checkbox" checked={recurringSuggestions} onChange={(e) => setRecurringSuggestions(e.target.checked)} className="mt-0.5 accent-[var(--color-accent)]" />
                    <span>
                        <span className="block font-semibold">{t("recurringSuggestions.label")}</span>
                        <span className="block text-xs text-ink-3">{t("recurringSuggestions.note")}</span>
                    </span>
                </label>
                <label className="flex items-start gap-2.5 text-sm text-ink">
                    <input type="checkbox" checked={inflationNotifications} onChange={(e) => setInflationNotifications(e.target.checked)} className="mt-0.5 accent-[var(--color-accent)]" />
                    <span>
                        <span className="block font-semibold">{t("inflationNotifications.label")}</span>
                        <span className="block text-xs text-ink-3">{t("inflationNotifications.note")}</span>
                    </span>
                </label>
                <fieldset>
                    <legend className={labelClass}>{t("theme.legend")}</legend>
                    <div className="mt-1 grid grid-cols-3 gap-2">
                        {(["light", "dark", "system"] as const).map((v) => (
                            <label
                                key={v}
                                className={`cursor-pointer rounded-[3px] border px-3 py-2.5 text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                                    theme === v ? "border-ink bg-sheet font-semibold text-ink" : "border-rule-strong text-ink-2 hover:border-ink-3"
                                }`}
                            >
                                <input type="radio" name="theme" value={v} checked={theme === v} onChange={() => setTheme(v)} className="sr-only" />
                                <span className="block">{t(`theme.${v}.label`)}</span>
                                <span className="block text-xs font-normal text-ink-3">{t(`theme.${v}.note`)}</span>
                            </label>
                        ))}
                    </div>
                </fieldset>
                <div className="border-t border-rule pt-5">
                    <Button type="submit" disabled={saving}>{saving ? t("saving") : t("save")}</Button>
                </div>
            </form>
        </div>
    );
}
