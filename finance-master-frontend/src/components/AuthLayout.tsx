"use client";

import React from "react";
import Link from "next/link";
import { useLocale, useTranslations } from "next-intl";
import { setGuestLocale } from "@/i18n/I18nProvider";
import { LOCALES } from "@/i18n/messages";

/** Oturumsuz sayfalar için dil anahtarı (kâğıt tonunda, tema anahtarıyla aynı görünüm). */
export function LanguageSwitch() {
    const locale = useLocale();
    const t = useTranslations("common.language");

    return (
        <div role="radiogroup" aria-label={t("label")} className="inline-flex rounded-[3px] border border-rule-strong p-0.5 text-ink-2">
            {LOCALES.map((value) => (
                <button
                    key={value}
                    type="button"
                    role="radio"
                    aria-checked={locale === value}
                    title={t(value)}
                    lang={value}
                    onClick={() => setGuestLocale(value)}
                    className={`inline-flex h-7 min-w-8 items-center justify-center rounded-[2px] px-1.5 text-xs font-semibold transition-colors ${locale === value ? "bg-paper-2 text-ink" : "hover:text-current"}`}
                >
                    <span aria-hidden>{value.toUpperCase()}</span>
                    <span className="sr-only">{t(value)}</span>
                </button>
            ))}
        </div>
    );
}

/**
 * Giriş ve kayıt sayfaları: solda defter kapağı (cilt bezi, etiket), sağda kâğıt üzerinde form.
 * Mobilde kapak üstte ince bir şerit olur.
 */
export default function AuthLayout({ title, children }: { title: string; children: React.ReactNode }) {
    const t = useTranslations("auth.layout");
    const tc = useTranslations("common");
    const tp = useTranslations("privacy");

    return (
        <div className="grid min-h-screen lg:grid-cols-[minmax(0,1fr)_minmax(0,1.1fr)]">
            <aside className="relative flex flex-col justify-between overflow-hidden bg-cloth px-6 py-6 text-cloth-ink lg:px-12 lg:py-12">
                {/* Kapak dikiş çizgisi */}
                <div className="pointer-events-none absolute inset-3 rounded-[6px] border border-dashed border-cloth-ink/20 lg:inset-6" aria-hidden />
                <p className="relative font-serif text-xl font-semibold">{tc("brand")}</p>

                {/* Kapak etiketi */}
                <div className="relative hidden max-w-sm self-center border-2 border-cloth-ink/70 px-8 py-7 text-center lg:block">
                    <div className="border-y border-cloth-ink/40 py-4">
                        <p className="font-serif text-[2rem] leading-tight font-semibold">{t("coverTitle")}</p>
                        <p className="mt-2 text-sm text-cloth-muted">{t("coverSubtitle")}</p>
                    </div>
                </div>

                <p className="relative hidden max-w-[36ch] text-sm text-cloth-muted lg:block">
                    {t("tagline")}
                </p>
            </aside>

            <div className="relative flex items-start justify-center bg-paper px-5 pt-16 pb-10 sm:items-center sm:py-10 lg:px-12">
                <div className="absolute top-4 right-4 lg:top-6 lg:right-6">
                    <LanguageSwitch />
                </div>
                <div className="settle w-full max-w-sm">
                    <h1 className="border-b border-ink pb-2 font-serif text-[2rem] font-semibold tracking-[-0.01em]">{title}</h1>
                    <div className="mt-6">{children}</div>
                    <p className="mt-10 text-xs text-ink-3">
                        <Link href="/gizlilik" className="underline underline-offset-2 hover:text-ink">{tp("link")}</Link>
                    </p>
                </div>
            </div>
        </div>
    );
}
