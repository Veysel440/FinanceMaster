"use client";

import React, { useEffect, useSyncExternalStore } from "react";
import { Monitor, Moon, Sun } from "lucide-react";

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

const OPTIONS: { value: ThemeMode; label: string; Icon: typeof Sun }[] = [
    { value: "light", label: "Açık", Icon: Sun },
    { value: "dark", label: "Koyu", Icon: Moon },
    { value: "system", label: "Sistem", Icon: Monitor },
];

/** Üç konumlu tema anahtarı (kapak üzerinde). */
export default function ThemeSwitch({ tone = "cloth" }: { tone?: "cloth" | "paper" }) {
    const mode = useThemeMode();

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
        <div role="radiogroup" aria-label="Tema" className={`inline-flex rounded-[3px] border p-0.5 ${base}`}>
            {OPTIONS.map(({ value, label, Icon }) => (
                <button
                    key={value}
                    type="button"
                    role="radio"
                    aria-checked={mode === value}
                    title={label}
                    onClick={() => applyTheme(value)}
                    className={`inline-flex h-7 w-8 items-center justify-center rounded-[2px] transition-colors ${mode === value ? active : "hover:text-current"}`}
                >
                    <Icon size={15} aria-hidden />
                    <span className="sr-only">{label}</span>
                </button>
            ))}
        </div>
    );
}
