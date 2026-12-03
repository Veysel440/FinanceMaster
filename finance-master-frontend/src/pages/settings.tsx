import React, { useEffect, useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage } from "../api/axios";
import { applyTheme, savedTheme } from "../components/ThemeSwitch";
import { Button, PageHeader, fieldClass, labelClass } from "../components/ui";
import { useAuth } from "../context/AuthContext";

type Theme = "light" | "dark" | "system";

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
        <div className="settle max-w-xl">
            <PageHeader title="Ayarlar" note="Tutarların ve tarihlerin nasıl yazılacağını seç." />
            <form onSubmit={handleSubmit} className="space-y-5">
                <label className={labelClass}>Para birimi
                    <select value={currency} onChange={(e) => setCurrency(e.target.value)} className={fieldClass}>
                        <option value="TRY">Türk lirası (TRY)</option>
                        <option value="USD">ABD doları (USD)</option>
                        <option value="EUR">Euro (EUR)</option>
                    </select>
                </label>
                <label className={labelClass}>Sayı ve tarih biçimi
                    <select value={locale} onChange={(e) => setLocale(e.target.value)} className={fieldClass}>
                        <option value="tr">Türkçe (1.299,99 ₺ · 3 Ara 2026)</option>
                        <option value="en">English (₺1,299.99 · Dec 3, 2026)</option>
                    </select>
                </label>
                <fieldset>
                    <legend className={labelClass}>Tema</legend>
                    <div className="mt-1 grid grid-cols-3 gap-2">
                        {([
                            { v: "light", l: "Açık", note: "Kâğıt" },
                            { v: "dark", l: "Koyu", note: "Gece defteri" },
                            { v: "system", l: "Sistem", note: "Cihaza uy" },
                        ] as const).map((o) => (
                            <label
                                key={o.v}
                                className={`cursor-pointer rounded-[3px] border px-3 py-2.5 text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                                    theme === o.v ? "border-ink bg-sheet font-semibold text-ink" : "border-rule-strong text-ink-2 hover:border-ink-3"
                                }`}
                            >
                                <input type="radio" name="theme" value={o.v} checked={theme === o.v} onChange={() => setTheme(o.v)} className="sr-only" />
                                <span className="block">{o.l}</span>
                                <span className="block text-xs font-normal text-ink-3">{o.note}</span>
                            </label>
                        ))}
                    </div>
                </fieldset>
                <div className="border-t border-rule pt-5">
                    <Button type="submit" disabled={saving}>{saving ? "Kaydediliyor…" : "Ayarları kaydet"}</Button>
                </div>
            </form>
        </div>
    );
}
