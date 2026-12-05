"use client";

import { useEffect } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import { LanguageSwitch } from "@/components/AuthLayout";
import { useAuth } from "@/context/AuthContext";

const SECTIONS = ["collect", "purpose", "retention", "sharing", "cookies", "security", "rights"] as const;

/**
 * Veri sorumlusunun iletişim adresi derleme sırasında verilir
 * (NEXT_PUBLIC_PRIVACY_CONTACT). Biçimi bozuksa gösterilmez.
 */
const CONTACT = (() => {
    const value = (process.env.NEXT_PUBLIC_PRIVACY_CONTACT ?? "").trim();
    return /^[^\s@<>"]+@[^\s@<>"]+\.[^\s@<>"]+$/.test(value) ? value : null;
})();

/**
 * KVKK aydınlatma metni. Oturum açmadan da okunur; metin dil dosyalarındadır
 * ve koddaki saklama süreleriyle (config/logging.php, config/accounts.php,
 * config/backup.php, config/demo.php) uyumlu tutulmalıdır.
 */
export default function PrivacyPage() {
    const t = useTranslations("privacy");
    const tc = useTranslations("common");
    const { user } = useAuth();

    // Sayfa başlığı seçili dile uyar (layout'taki başlık yalnızca ilk yükleme içindir).
    const metaTitle = t("metaTitle");
    useEffect(() => {
        document.title = `${metaTitle} · Finance Master`;
    }, [metaTitle]);

    return (
        <div className="min-h-screen bg-paper text-ink">
            <header className="border-b border-rule">
                <div className="mx-auto flex max-w-3xl items-center justify-between gap-4 px-5 py-4">
                    <Link href={user ? "/" : "/login"} className="font-serif text-lg font-semibold hover:text-accent">
                        {tc("brand")}
                    </Link>
                    <LanguageSwitch />
                </div>
            </header>

            <article className="mx-auto max-w-3xl px-5 py-10 sm:py-14">
                <h1 className="border-b border-ink pb-2 font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] sm:text-[2.5rem]">
                    {t("title")}
                </h1>
                <p className="mt-2 text-sm text-ink-3">{t("updated")}</p>
                <p className="mt-6 max-w-[68ch] text-[1.05rem] leading-relaxed text-ink-2">{t("intro")}</p>

                <nav aria-labelledby="gizlilik-icindekiler" className="mt-8 rounded-[3px] border border-rule p-4">
                    <h2 id="gizlilik-icindekiler" className="text-xs font-semibold tracking-wide text-ink-3 uppercase">{t("toc")}</h2>
                    <ol className="mt-2 grid gap-1 text-sm sm:grid-cols-2">
                        {SECTIONS.map((key, i) => (
                            <li key={key}>
                                <a href={`#${key}`} className="text-accent underline-offset-2 hover:underline">
                                    <span className="tabular-nums">{i + 1}.</span> {t(`sections.${key}.title`)}
                                </a>
                            </li>
                        ))}
                        <li>
                            <a href="#contact" className="text-accent underline-offset-2 hover:underline">
                                <span className="tabular-nums">{SECTIONS.length + 1}.</span> {t("contact.title")}
                            </a>
                        </li>
                    </ol>
                </nav>

                {SECTIONS.map((key, i) => (
                    <section key={key} id={key} aria-labelledby={`${key}-baslik`} className="mt-10 scroll-mt-6">
                        <h2 id={`${key}-baslik`} className="font-serif text-xl font-semibold">
                            <span className="text-ink-3 tabular-nums">{i + 1}.</span> {t(`sections.${key}.title`)}
                        </h2>
                        <ul className="mt-3 max-w-[68ch] list-disc space-y-2 pl-5 leading-relaxed text-ink-2 marker:text-ink-3">
                            {(t.raw(`sections.${key}.items`) as string[]).map((item) => (
                                <li key={item}>{item}</li>
                            ))}
                        </ul>
                    </section>
                ))}

                <section id="contact" aria-labelledby="contact-baslik" className="mt-10 scroll-mt-6">
                    <h2 id="contact-baslik" className="font-serif text-xl font-semibold">
                        <span className="text-ink-3 tabular-nums">{SECTIONS.length + 1}.</span> {t("contact.title")}
                    </h2>
                    <p className="mt-3 max-w-[68ch] leading-relaxed text-ink-2">
                        {CONTACT ? (
                            <>
                                {t("contact.withEmail")}{" "}
                                <a href={`mailto:${CONTACT}`} className="font-medium text-accent underline underline-offset-2">
                                    {CONTACT}
                                </a>
                            </>
                        ) : (
                            t("contact.withoutEmail")
                        )}
                    </p>
                </section>

                <p className="mt-12 border-t border-rule pt-6 text-sm">
                    <Link href={user ? "/profile" : "/login"} className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">
                        {t("back")}
                    </Link>
                </p>
            </article>
        </div>
    );
}
