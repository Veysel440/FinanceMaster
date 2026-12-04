import React, { useEffect, useState } from "react";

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

export default function ThemeSwitch() {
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

    return (
        <label className="inline-flex items-center gap-2 text-sm">
            <span className="sr-only md:not-sr-only">Tema</span>
            <select
                className="rounded border bg-white px-2 py-1 text-gray-900 dark:bg-gray-800 dark:text-gray-100"
                value={mode}
                onChange={(e) => change(e.target.value as Mode)}
            >
                <option value="system">Sistem</option>
                <option value="light">Açık</option>
                <option value="dark">Koyu</option>
            </select>
        </label>
    );
}
