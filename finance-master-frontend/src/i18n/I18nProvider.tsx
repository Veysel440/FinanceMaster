"use client";

import React, { useEffect, useSyncExternalStore } from "react";
import { NextIntlClientProvider } from "next-intl";
import { useAuth } from "@/context/AuthContext";
import { MESSAGES, isLocale, type Locale } from "./messages";

const STORAGE_KEY = "locale";
const listeners = new Set<() => void>();

/** Oturumsuz sayfalarda (giriş, kayıt) kullanılan dil tercihi. */
function storedLocale(): Locale {
    const saved = localStorage.getItem(STORAGE_KEY);
    if (isLocale(saved)) return saved;
    return navigator.language.toLowerCase().startsWith("tr") ? "tr" : "en";
}

/** Oturumsuz sayfalarda dil seçimini saklar (giriş ekranındaki dil anahtarı). */
export function setGuestLocale(locale: Locale) {
    localStorage.setItem(STORAGE_KEY, locale);
    listeners.forEach((l) => l());
}

function subscribe(listener: () => void) {
    listeners.add(listener);
    return () => listeners.delete(listener);
}

const browserTimeZone = () => Intl.DateTimeFormat().resolvedOptions().timeZone;

/**
 * Arayüz dili: oturum varsa kullanıcının ayarı, yoksa tarayıcıda saklanan
 * tercih ya da tarayıcı dili. URL'de dil öneki yoktur; aynı adres iki dilde
 * çalışır. Sunucu Türkçe çizer, istemci gerekirse hidrasyondan sonra geçer.
 */
export default function I18nProvider({ children }: { children: React.ReactNode }) {
    const { user } = useAuth();
    const guest = useSyncExternalStore(subscribe, storedLocale, () => "tr" as Locale);
    const timeZone = useSyncExternalStore(subscribe, browserTimeZone, () => "Europe/Istanbul");
    const locale: Locale = user && isLocale(user.locale) ? user.locale : guest;

    // Ekran okuyucular doğru telaffuz etsin; sonraki ziyarette ilk boyama da bu dilde olsun.
    useEffect(() => {
        document.documentElement.lang = locale;
        localStorage.setItem(STORAGE_KEY, locale);
    }, [locale]);

    return (
        <NextIntlClientProvider locale={locale} messages={MESSAGES[locale]} timeZone={timeZone}>
            {children}
        </NextIntlClientProvider>
    );
}
