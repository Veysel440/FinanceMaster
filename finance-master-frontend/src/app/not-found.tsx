"use client";

import Link from "next/link";
import { useTranslations } from "next-intl";

export default function NotFound() {
    const t = useTranslations("common.notFound");
    return (
        <main id="icerik" className="flex min-h-screen items-center justify-center px-6">
            <div className="max-w-sm text-center">
                <p className="figures font-serif text-[4rem] leading-none font-semibold text-ink-3">404</p>
                <h1 className="mt-3 font-serif text-2xl font-semibold">{t("title")}</h1>
                <p className="mt-2 text-sm text-ink-2">{t("body")}</p>
                <Link href="/" className="mt-6 inline-flex rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink hover:bg-accent-hover">
                    {t("back")}
                </Link>
            </div>
        </main>
    );
}
