import { getLocales } from "expo-localization";
import React, { createContext, useContext, useEffect, useMemo, useState } from "react";
import { IntlProvider } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { useAuth } from "@/auth/AuthContext";
import { read, write } from "@/auth/vault";
import { decimalText, formatPrice } from "@/utils/assets";
import { formatDate, formatDay, formatMoney, formatMonth, formatMonthName, formatShortDay, formatShortMonth, formatTime, formatWeekday, formatWhole, percentText, shareText } from "@/utils/format";
import { MESSAGES, type Locale } from "./messages";

type Preferences = {
    locale: Locale;
    /** Gizlilik modu: tutarlar ••• olarak yazılır. */
    hidden: boolean;
    setHidden: (hidden: boolean) => void;
};

const PreferencesContext = createContext<Preferences | null>(null);

const deviceLocale: Locale = getLocales()[0]?.languageCode === "tr" ? "tr" : "en";

/** Arayüz dili: oturum varsa kullanıcının ayarı, yoksa telefonun dili. */
export function PreferencesProvider({ children }: { children: React.ReactNode }) {
    const { user } = useAuth();
    const [hidden, setHidden] = useState(false);
    const locale: Locale = user === null ? deviceLocale : user.locale === "en" ? "en" : "tr";

    useEffect(() => {
        void read("privacy").then((saved) => setHidden(saved === "on"));
    }, []);

    const value = useMemo<Preferences>(
        () => ({
            locale,
            hidden,
            setHidden: (next) => {
                setHidden(next);
                void write("privacy", next ? "on" : null);
            },
        }),
        [locale, hidden],
    );

    return (
        <PreferencesContext.Provider value={value}>
            <IntlProvider locale={locale} messages={MESSAGES[locale]} timeZone={Intl.DateTimeFormat().resolvedOptions().timeZone}>
                {children}
            </IntlProvider>
        </PreferencesContext.Provider>
    );
}

export function usePreferences(): Preferences {
    const value = useContext(PreferencesContext);
    if (value === null) throw new Error("usePreferences, PreferencesProvider içinde kullanılmalı");
    return value;
}

/** Seçili dile ve gizlilik moduna göre biçimlendiriciler. */
export function useFormat() {
    const { locale, hidden } = usePreferences();
    return useMemo(
        () => ({
            money: (amount: string | number, currency: string) => formatMoney(amount, currency, locale, hidden),
            /** Eksi işaretiyle; `plus` verilirse artı da yazılır (fark ve değişim). */
            signed: (amount: string | number, currency: string, plus = false) => {
                const minor = minorOf(amount);
                return `${minor < 0 ? "−" : plus && minor > 0 ? "+" : ""}${formatMoney(amount, currency, locale, hidden)}`;
            },
            date: (day: string) => formatDate(day, locale),
            day: (day: string) => formatDay(day, locale),
            shortDay: (day: string) => formatShortDay(day, locale),
            weekday: (day: string) => formatWeekday(day, locale),
            month: (month: string) => formatMonth(month, locale),
            monthName: (month: string) => formatMonthName(month, locale),
            shortMonth: (month: string) => formatShortMonth(month, locale),
            time: (iso: string) => formatTime(iso, locale),
            /** Kuruşsuz eksen değeri. Gizliyken grafik hiç çizilmediği için gizlemez. */
            whole: (minor: number, currency: string) => formatWhole(minor, currency, locale),
            percent: (percent: string) => percentText(percent, locale),
            /** Altın, gümüş ve döviz miktarı. Fiyatı belli varlığın miktarı tutarını ele verir: gizlenir. */
            quantity: (quantity: string) => (hidden ? "•••" : decimalText(quantity, locale)),
            /** Birim fiyat piyasa bilgisidir, gizlenmez. */
            price: (price: string) => formatPrice(price, locale),
            share: (minor: number, totalMinor: number) => shareText(minor, totalMinor, locale),
        }),
        [locale, hidden],
    );
}
