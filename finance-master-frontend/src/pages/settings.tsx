import React, { useEffect, useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage } from "../api/axios";
import { applyTheme, savedTheme } from "../components/ThemeSwitch";
import { useAuth } from "../context/AuthContext";

type Theme = "light" | "dark" | "system";
const field = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

export default function Settings() {
    const { user, refreshUser } = useAuth();
    const [currency, setCurrency] = useState("TRY");
    const [locale, setLocale] = useState("tr");
    const [theme, setTheme] = useState<Theme>("system");
    const [saving, setSaving] = useState(false);

    useEffect(() => {
        if (user) {
            setCurrency(user.currency ?? "TRY");
            setLocale(user.locale ?? "tr");
        }
        setTheme(savedTheme());
    }, [user]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.put("/settings", { currency, locale });
            await refreshUser();
            applyTheme(theme);
            toast.success("Ayarlar kaydedildi.");
        } catch (err) {
            toast.error(errorMessage(err, "Ayarlar kaydedilemedi."));
        } finally {
            setSaving(false);
        }
    };

    return (
        <div className="mx-auto max-w-lg space-y-4 p-4">
            <h1 className="text-2xl font-bold">Ayarlar</h1>
            <form onSubmit={handleSubmit} className="space-y-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <label className="block text-sm">Para birimi
                    <select value={currency} onChange={(e) => setCurrency(e.target.value)} className={field}>
                        <option value="TRY">Türk lirası (TRY)</option>
                        <option value="USD">ABD doları (USD)</option>
                        <option value="EUR">Euro (EUR)</option>
                    </select>
                </label>
                <label className="block text-sm">Sayı ve tarih biçimi
                    <select value={locale} onChange={(e) => setLocale(e.target.value)} className={field}>
                        <option value="tr">Türkçe</option>
                        <option value="en">English</option>
                    </select>
                </label>
                <label className="block text-sm">Tema
                    <select value={theme} onChange={(e) => setTheme(e.target.value as Theme)} className={field}>
                        <option value="system">Sistem</option>
                        <option value="light">Açık</option>
                        <option value="dark">Koyu</option>
                    </select>
                </label>
                <button type="submit" disabled={saving} className="w-full rounded bg-blue-600 p-2 text-white disabled:opacity-60">
                    {saving ? "Kaydediliyor…" : "Kaydet"}
                </button>
            </form>
        </div>
    );
}
