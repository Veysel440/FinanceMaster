"use client";

import React, { useEffect, useSyncExternalStore } from "react";
import { Monitor, Moon, Sun } from "lucide-react";
import { useTranslations } from "next-intl";

export type ThemeMode = "light" | "dark" | "system";

const listeners = new Set<() => void>();

function prefersDark() {
    return window.matchMedia("(prefers-color-scheme: dark)").matches;
}

/** Temayı uygular, saklar ve aboneleri haberdar eder. */
export function applyTheme(mode: ThemeMode) {
    document.documentElement.classList.toggle("dark", mode === "dark" || (mode === "system" && prefersDark()));
    localStorage.setItem("theme", mode);
    listeners.forEach((l) => l());
}

export function savedTheme(): ThemeMode {
    const v = typeof window !== "undefined" ? localStorage.getItem("theme") : null;
    return v === "light" || v === "dark" ? v : "system";
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

/** Kayıtlı tema; sunucuda "system". İlk boyamadaki sınıfı kök düzendeki betik koyar. */
export function useThemeMode(): ThemeMode {
    return useSyncExternalStore(subscribe, savedTheme, () => "system");
}

// Seçenek değeri, common.theme altındaki ileti anahtarıyla aynıdır.
const OPTIONS: { value: ThemeMode; Icon: typeof Sun }[] = [
    { value: "light", Icon: Sun },
    { value: "dark", Icon: Moon },
    { value: "system", Icon: Monitor },
];

/** Üç konumlu tema anahtarı (kapak üzerinde). */
export default function ThemeSwitch({ tone = "cloth" }: { tone?: "cloth" | "paper" }) {
    const mode = useThemeMode();
    const t = useTranslations("common.theme");

    // "Sistem" seçiliyken işletim sistemi teması değişirse takip et.
    useEffect(() => {
        if (mode !== "system") return;
        const mq = window.matchMedia("(prefers-color-scheme: dark)");
        const onChange = () => applyTheme("system");
        mq.addEventListener("change", onChange);
        return () => mq.removeEventListener("change", onChange);
    }, [mode]);

    const base = tone === "cloth" ? "border-cloth-ink/20 text-cloth-muted" : "border-rule-strong text-ink-2";
    const active = tone === "cloth" ? "bg-cloth-ink/15 text-cloth-ink" : "bg-paper-2 text-ink";

    return (
        <div role="radiogroup" aria-label={t("label")} className={`inline-flex rounded-[3px] border p-0.5 ${base}`}>
            {OPTIONS.map(({ value, Icon }) => (
                <button
                    key={value}
                    type="button"
                    role="radio"
                    aria-checked={mode === value}
                    title={t(value)}
                    onClick={() => applyTheme(value)}
                    className={`inline-flex h-7 w-8 items-center justify-center rounded-[2px] transition-colors ${mode === value ? active : "hover:text-current"}`}
                >
                    <Icon size={15} aria-hidden />
                    <span className="sr-only">{t(value)}</span>
                </button>
            ))}
        </div>
    );
}
