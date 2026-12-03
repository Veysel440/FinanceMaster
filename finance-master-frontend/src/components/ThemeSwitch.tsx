import React, { useEffect, useState } from "react";
import { Monitor, Moon, Sun } from "lucide-react";

type Mode = "light" | "dark" | "system";

export function applyTheme(mode: Mode) {
    const prefersDark = window.matchMedia("(prefers-color-scheme: dark)").matches;
    document.documentElement.classList.toggle("dark", mode === "dark" || (mode === "system" && prefersDark));
    localStorage.setItem("theme", mode);
}

export function savedTheme(): Mode {
    const v = typeof window !== "undefined" ? localStorage.getItem("theme") : null;
    return v === "light" || v === "dark" ? v : "system";
}

const OPTIONS: { value: Mode; label: string; Icon: typeof Sun }[] = [
    { value: "light", label: "Açık", Icon: Sun },
    { value: "dark", label: "Koyu", Icon: Moon },
    { value: "system", label: "Sistem", Icon: Monitor },
];

/** Üç konumlu tema anahtarı (kapak üzerinde). */
export default function ThemeSwitch({ tone = "cloth" }: { tone?: "cloth" | "paper" }) {
    const [mode, setMode] = useState<Mode>("system");

    useEffect(() => {
        const saved = savedTheme();
        setMode(saved);
        applyTheme(saved);
    }, []);

    const change = (v: Mode) => {
        applyTheme(v);
        setMode(v);
    };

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
                    onClick={() => change(value)}
                    className={`inline-flex h-7 w-8 items-center justify-center rounded-[2px] transition-colors ${mode === value ? active : "hover:text-current"}`}
                >
                    <Icon size={15} aria-hidden />
                    <span className="sr-only">{label}</span>
                </button>
            ))}
        </div>
    );
}
