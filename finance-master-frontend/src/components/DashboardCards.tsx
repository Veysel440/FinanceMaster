"use client";

import React from "react";
import { useTranslations } from "next-intl";
import { formatMoney } from "../utils/format";
import type { Summary } from "../api/types";

type Props = { summary: Summary; currency: string; locale: string; title?: string };

/**
 * Defter usulü özet: gelir ve gider satırları, altta çift çizgili net toplam.
 * Kart dizisi yerine muhasebe defterindeki toplam bloğu.
 */
export default function DashboardCards({ summary, currency, locale, title }: Props) {
    const t = useTranslations("common.summary");
    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), currency, locale);
    const net = Number(summary.balance);

    return (
        <section aria-label={title ?? t("title")} className="max-w-md">
            <dl className="text-[0.95rem]">
                <div className="flex items-baseline justify-between gap-6 border-b border-rule py-2">
                    <dt className="text-ink-2">{t("income")}</dt>
                    <dd className="figures text-income"><span aria-hidden>+</span>{money(summary.income)}</dd>
                </div>
                <div className="flex items-baseline justify-between gap-6 border-b border-ink py-2">
                    <dt className="text-ink-2">{t("expense")}</dt>
                    <dd className="figures text-ink"><span aria-hidden>−</span>{money(summary.expense)}</dd>
                </div>
                <div className="flex items-baseline justify-between gap-6 pt-2">
                    <dt className="font-semibold text-ink">{t("net")}</dt>
                    <dd className={`figures double-rule pb-0.5 font-serif text-xl font-semibold ${net < 0 ? "text-danger" : "text-ink"}`}>
                        {net < 0 ? "−" : ""}{money(net)}
                    </dd>
                </div>
            </dl>
        </section>
    );
}
