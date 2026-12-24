import React from "react";
import { useTranslations } from "next-intl";
import { formatMoney } from "../utils/format";

/** Ortak form denetimi sınıfı: kâğıt üzerinde alt çizgili alan. */
export const fieldClass =
    "mt-1 block w-full rounded-[3px] border border-rule-strong bg-sheet px-3 py-2 text-ink placeholder:text-ink-3 " +
    "transition-colors hover:border-ink-3 focus:border-accent focus:outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-accent " +
    "disabled:cursor-not-allowed disabled:opacity-60";

export const labelClass = "block text-sm font-medium text-ink-2";

type ButtonVariant = "primary" | "quiet" | "danger" | "link";

const variants: Record<ButtonVariant, string> = {
    primary: "bg-accent text-accent-ink hover:bg-accent-hover px-4 py-2 font-semibold",
    quiet: "border border-rule-strong text-ink hover:border-ink-3 hover:bg-paper-2 px-3 py-2",
    danger: "text-danger hover:bg-danger-wash px-2 py-1",
    link: "text-ink-2 underline decoration-rule-strong hover:text-ink hover:decoration-ink px-1 py-1",
};

export function Button({
    variant = "primary",
    className = "",
    ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & { variant?: ButtonVariant }) {
    return (
        <button
            {...props}
            className={`inline-flex items-center justify-center gap-1.5 rounded-[3px] text-sm transition-colors duration-150 disabled:cursor-not-allowed disabled:opacity-55 ${variants[variant]} ${className}`}
        />
    );
}

/** Sayfa başlığı: serif başlık, isteğe bağlı açıklama ve sağda eylem. */
export function PageHeader({ title, note, action }: { title: string; note?: React.ReactNode; action?: React.ReactNode }) {
    return (
        <header className="mb-6 flex flex-wrap items-end justify-between gap-x-6 gap-y-3 border-b border-ink pb-3">
            <div>
                <h1 className="font-serif text-[2rem] leading-tight font-semibold tracking-[-0.01em] text-ink sm:text-[2.5rem]">{title}</h1>
                {note && <p className="mt-1 max-w-[60ch] text-sm text-ink-2">{note}</p>}
            </div>
            {action}
        </header>
    );
}

/** Defter yaprağı: başlıklı bölüm. */
export function Sheet({
    title,
    aside,
    children,
    className = "",
    id,
}: {
    title?: string;
    aside?: React.ReactNode;
    children: React.ReactNode;
    className?: string;
    id?: string;
}) {
    const headingId = id ? `${id}-baslik` : undefined;
    return (
        <section id={id} aria-labelledby={headingId} className={`rounded-[4px] border border-rule bg-sheet ${className}`}>
            {title && (
                <div className="flex items-baseline justify-between gap-3 border-b border-rule px-4 py-3">
                    <h2 id={headingId} className="font-serif text-lg font-semibold text-ink">{title}</h2>
                    {aside}
                </div>
            )}
            {children}
        </section>
    );
}

/**
 * Tutar gösterimi. Gider "−" ile, gelir "+" ile yazılır;
 * renk yalnızca yardımcıdır, anlam işaretle ve ekran okuyucu metniyle taşınır.
 * Eksi gider geri alınan paradır (ADR 0071) ve "+" ile yazılır.
 */
export function Amount({
    value,
    currency,
    locale,
    kind,
    className = "",
}: {
    value: number | string;
    currency: string;
    locale: string;
    kind?: "income" | "expense";
    className?: string;
}) {
    const t = useTranslations("common.amount");
    const refund = kind === "expense" && Number(value) < 0;
    const sign = kind === "income" || refund ? "+" : kind === "expense" ? "−" : "";
    const color = kind === "income" ? "text-income" : "text-ink";
    return (
        <span className={`figures whitespace-nowrap ${color} ${className}`}>
            {sign && <span aria-hidden>{sign}</span>}
            {formatMoney(Math.abs(Number(value)), currency, locale)}
            {kind && <span className="sr-only">{refund ? t("refund") : kind === "income" ? t("income") : t("expense")}</span>}
        </span>
    );
}

/** Rozet: durum etiketi. */
export function Tag({ tone = "plain", children }: { tone?: "plain" | "good" | "bad" | "accent"; children: React.ReactNode }) {
    const tones = {
        plain: "border-rule-strong text-ink-2",
        good: "border-income/50 text-income",
        bad: "border-danger/50 text-danger",
        accent: "border-accent/60 text-accent",
    };
    return (
        <span className={`inline-flex items-center rounded-[2px] border px-1.5 py-px text-[0.7rem] font-semibold tracking-wide uppercase ${tones[tone]}`}>
            {children}
        </span>
    );
}
