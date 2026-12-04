"use client";

import { useTranslations } from "next-intl";

/** Klavye kullanıcıları için ilk odak: gezinmeyi atlayıp içeriğe geçer. */
export default function SkipLink() {
    const t = useTranslations("common");
    return (
        <a
            href="#icerik"
            className="sr-only z-[60] rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink focus:not-sr-only focus:fixed focus:top-3 focus:left-3"
        >
            {t("skipLink")}
        </a>
    );
}
