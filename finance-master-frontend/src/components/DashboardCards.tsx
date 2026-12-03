import React from "react";
import { formatMoney } from "../utils/format";
import type { Summary } from "../api/types";

type Props = { summary: Summary; currency: string; locale: string };

export default function DashboardCards({ summary, currency, locale }: Props) {
    const cards = [
        { label: "Gelir", value: summary.income, sign: "+", className: "text-green-700 dark:text-green-400" },
        { label: "Gider", value: summary.expense, sign: "−", className: "text-red-700 dark:text-red-400" },
        { label: "Bakiye", value: summary.balance, sign: "", className: "text-blue-700 dark:text-blue-400" },
    ];

    return (
        <section aria-label="Bu ayın özeti" className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            {cards.map((c) => (
                <div key={c.label} className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                    <div className="text-sm opacity-70">{c.label}</div>
                    <div className={`tabular-nums text-2xl font-bold ${c.className}`}>
                        {c.sign && <span aria-hidden>{c.sign} </span>}
                        {formatMoney(c.value, currency, locale)}
                    </div>
                </div>
            ))}
        </section>
    );
}
