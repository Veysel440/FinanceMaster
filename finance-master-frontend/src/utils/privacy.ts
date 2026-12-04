"use client";

import { useSyncExternalStore } from "react";

/**
 * Gizlilik modu: açıkken tüm tutarlar "•••" olarak yazılır (kalabalık bir
 * ortamda ekranı açarken). Tercih bu tarayıcıda saklanır. Biçimlendirme tek
 * yerden (formatMoney) yapıldığı için ayrı bileşen değişikliği gerekmez;
 * içerik alanı mod değişince yeniden çizilir.
 */
const STORAGE_KEY = "privacy";
const listeners = new Set<() => void>();
let cached: boolean | null = null;

export function isMoneyHidden(): boolean {
    if (typeof window === "undefined") return false;
    if (cached === null) cached = localStorage.getItem(STORAGE_KEY) === "on";
    return cached;
}

export function setMoneyHidden(hidden: boolean) {
    cached = hidden;
    localStorage.setItem(STORAGE_KEY, hidden ? "on" : "off");
    listeners.forEach((l) => l());
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

export function useMoneyHidden(): boolean {
    return useSyncExternalStore(subscribe, isMoneyHidden, () => false);
}

/** Biçimlenmiş tutardaki rakamları maskeler; para birimi simgesi ve işaret yerinde kalır. */
export function maskParts(parts: Intl.NumberFormatPart[]): string {
    let masked = false;
    return parts
        .map((p) => {
            if (["integer", "group", "decimal", "fraction", "compact"].includes(p.type)) {
                if (masked) return "";
                masked = true;
                return "•••";
            }
            return p.value;
        })
        .join("");
}
