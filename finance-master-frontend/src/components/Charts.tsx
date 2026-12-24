"use client";

import React from "react";
import { useTranslations } from "next-intl";
import { formatMoney, formatMonth, isoDate } from "../utils/format";
import { fromMinor, sumMinor } from "../utils/money";
import { isMoneyHidden, maskParts } from "../utils/privacy";
import type { budgetUsage } from "../utils/budget";
import { EmptyState } from "./StateViews";

type Fmt = { currency: string; locale: string };

const intlLocale = (locale: string) => (locale === "en" ? "en-US" : "tr-TR");

/** Eksen etiketleri için kısa tutar: 62 B, 1,2 Mn */
export function compactMoney(v: number, locale: string) {
    const format = new Intl.NumberFormat(intlLocale(locale), { notation: "compact", maximumFractionDigits: 1 });
    return isMoneyHidden() ? maskParts(format.formatToParts(v)) : format.format(v);
}

/** Gizlilik modunda çubuk boyu da tutarı ele verir; grafik yerine bu not yazılır. */
export function HiddenChart() {
    const t = useTranslations("common.charts");
    return <p className="text-sm text-ink-3">{t("hidden")}</p>;
}

/**
 * Son 12 ay: her ay için yan yana iki sütun (gelir yeşil mürekkep, gider siyah mürekkep).
 * Ekran okuyucular için aynı veri tablo olarak da verilir.
 */
export function TrendChart({ rows, currency, locale }: { rows: { month: string; income: number; expense: number }[] } & Fmt) {
    const t = useTranslations("common.charts");
    if (rows.length === 0) return <EmptyState title={t("trendEmptyTitle")} hint={t("trendEmptyHint")} />;
    if (isMoneyHidden()) return <HiddenChart />;
    const max = Math.max(...rows.flatMap((r) => [r.income, r.expense]), 1);
    const ticks = [1, 0.5, 0];
    const shortMonth = (m: string) => {
        const [y, mo] = m.split("-").map(Number);
        return new Intl.DateTimeFormat(intlLocale(locale), { month: "short" }).format(new Date(y, mo - 1, 1));
    };

    return (
        <figure>
            <div className="flex gap-3" aria-hidden>
                <div className="figures flex h-48 flex-col justify-between pb-6 text-right text-[0.7rem] text-ink-3">
                    {ticks.map((t) => <span key={t}>{compactMoney(max * t, locale)}</span>)}
                </div>
                <div className="relative flex-1">
                    <div className="absolute inset-x-0 top-0 bottom-6 flex flex-col justify-between">
                        {ticks.map((t) => <div key={t} className="border-t border-rule" />)}
                    </div>
                    <div className="relative flex h-48 items-end gap-1 sm:gap-2">
                        {rows.map((r) => (
                            <div key={r.month} className="group flex h-full min-w-0 flex-1 flex-col justify-end">
                                <div className="flex flex-1 items-end justify-center gap-[3px] pb-0">
                                    <div
                                        className="w-full max-w-3 rounded-t-[1px] bg-income/85 transition-opacity group-hover:opacity-100"
                                        style={{ height: `${(r.income / max) * 100}%` }}
                                        title={t("incomeTitle", { month: formatMonth(r.month, locale), amount: formatMoney(r.income, currency, locale) })}
                                    />
                                    <div
                                        className="w-full max-w-3 rounded-t-[1px] bg-ink/85"
                                        style={{ height: `${Math.max(0, r.expense / max) * 100}%` }}
                                        title={t("expenseTitle", { month: formatMonth(r.month, locale), amount: formatMoney(r.expense, currency, locale) })}
                                    />
                                </div>
                                <div className="h-6 truncate pt-1.5 text-center text-[0.68rem] text-ink-3">{shortMonth(r.month)}</div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
            <figcaption className="mt-3 flex gap-5 text-xs text-ink-2" aria-hidden>
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-[1px] bg-income/85" /> {t("income")}</span>
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-[1px] bg-ink/85" /> {t("expense")}</span>
            </figcaption>
            {/* sr-only tabloda genişliği sınırlamaz, dar ekranda sayfa kayar; sarmalayıcıda sınırlar. */}
            <div className="sr-only">
                <table>
                    <caption>{t("trendCaption")}</caption>
                    <thead><tr><th>{t("month")}</th><th>{t("income")}</th><th>{t("expense")}</th></tr></thead>
                    <tbody>
                        {rows.map((r) => (
                            <tr key={r.month}>
                                <th scope="row">{formatMonth(r.month, locale)}</th>
                                <td>{formatMoney(r.income, currency, locale)}</td>
                                <td>{formatMoney(r.expense, currency, locale)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </figure>
    );
}

/** Kategoriye göre giderler: defter satırı + oransal mürekkep çizgisi. */
export function CategoryBars({ rows: all, currency, locale, limit }: { rows: { category: string; total: number }[]; limit?: number } & Fmt) {
    const t = useTranslations("common.charts");
    // İadesi giderini geçen kategori çubuk ve pay olarak gösterilemez (ADR 0071).
    const rows = all.filter((r) => r.total > 0);
    if (rows.length === 0) return <EmptyState title={t("categoryEmptyTitle")} hint={t("categoryEmptyHint")} />;
    const total = fromMinor(sumMinor(rows.map((r) => r.total))) || 1;
    const shown = limit ? rows.slice(0, limit) : rows;
    const rest = limit ? fromMinor(sumMinor(rows.slice(limit).map((r) => r.total))) : 0;
    const list = rest > 0 ? [...shown, { category: t("other"), total: rest }] : shown;
    const max = Math.max(...list.map((r) => r.total), 1);

    return (
        <table className="w-full text-sm">
            <caption className="sr-only">{t("categoryCaption")}</caption>
            <thead className="sr-only">
                <tr><th>{t("category")}</th><th>{t("amount")}</th><th>{t("share")}</th></tr>
            </thead>
            <tbody>
                {list.map((r) => {
                    const share = (r.total / total) * 100;
                    return (
                        <tr key={r.category} className="border-b border-rule last:border-0">
                            <th scope="row" className="w-[38%] py-2.5 pr-3 text-left font-normal">
                                <span className="block truncate text-ink">{r.category}</span>
                                <span className="mt-1.5 block h-1.5 rounded-[1px] bg-paper-2" aria-hidden>
                                    <span className="block h-full rounded-[1px] bg-ink" style={{ width: `${(r.total / max) * 100}%` }} />
                                </span>
                            </th>
                            <td className="figures py-2.5 text-right text-ink">{formatMoney(r.total, currency, locale)}</td>
                            <td className="figures w-14 py-2.5 text-right text-ink-3">{t("sharePercent", { value: share.toLocaleString(intlLocale(locale), { maximumFractionDigits: share < 10 ? 1 : 0 }) })}</td>
                        </tr>
                    );
                })}
            </tbody>
        </table>
    );
}

/** Geriye dönük uyumluluk: eski adla da kullanılabilsin. */
export const CategoryPie = CategoryBars;

/**
 * Günlük harcama ısı haritası: ayın günleri haftalara dizilir (Pzt başlar),
 * mürekkep yoğunluğu harcamayla artar. Gelecek günler noktalı çerçeveyle boş bırakılır.
 */
export function MonthHeatmap({ month, days, currency, locale }: { month: string; days: Record<string, number> } & Fmt) {
    const t = useTranslations("common.charts");
    const [y, m] = month.split("-").map(Number);
    const first = new Date(y, m - 1, 1);
    const count = new Date(y, m, 0).getDate();
    const offset = (first.getDay() + 6) % 7; // Pazartesi = 0
    const today = isoDate(new Date());
    // Gelecek günlerin tutarı gösterilmez; geçmişin tonunu da değiştirmez.
    const values = Object.entries(days).filter(([date]) => date <= today).map(([, v]) => v);
    const max = Math.max(...values, 1);
    // Gizlilik modunda ton da tutarı ele verir; yalnızca harcama olan gün belli olur.
    const levels = isMoneyHidden() ? 1 : 4;
    const level = (v: number) => (v <= 0 ? 0 : Math.min(levels, Math.ceil((v / max) * levels)));
    const weekdays = Array.from({ length: 7 }, (_, i) =>
        new Intl.DateTimeFormat(intlLocale(locale), { weekday: "short" }).format(new Date(2024, 0, 1 + i)),
    );
    const cells: (null | { date: string; day: number; value: number; future: boolean })[] = [
        ...Array.from({ length: offset }, () => null),
        ...Array.from({ length: count }, (_, i) => {
            const date = isoDate(new Date(y, m - 1, i + 1));
            return { date, day: i + 1, value: days[date] ?? 0, future: date > today };
        }),
    ];
    const longDate = (d: string) =>
        new Intl.DateTimeFormat(intlLocale(locale), { day: "numeric", month: "long", weekday: "long" }).format(new Date(d));

    return (
        <div className="mx-auto max-w-[24rem]">
            <div className="grid grid-cols-7 gap-1.5 text-center text-[0.68rem] font-medium text-ink-3" aria-hidden>
                {weekdays.map((d, i) => <span key={i}>{d}</span>)}
            </div>
            <ol className="mt-1.5 grid grid-cols-7 gap-1.5" aria-label={t("dailySpending")}>
                {cells.map((c, i) =>
                    c === null ? (
                        <li key={`b${i}`} aria-hidden />
                    ) : (
                        <li
                            key={c.date}
                            title={c.future ? undefined : t("dayAmount", { date: longDate(c.date), amount: formatMoney(c.value, currency, locale) })}
                            className={
                                "relative flex aspect-square items-start justify-start rounded-[3px] p-1 text-[0.65rem] leading-none figures " +
                                (c.future ? "border border-dashed border-rule-strong text-ink-3" : "") +
                                (c.date === today ? " ring-2 ring-accent ring-offset-1 ring-offset-sheet" : "")
                            }
                            style={c.future ? undefined : { background: `var(--heat-${level(c.value)})` }}
                        >
                            <span className={!c.future && level(c.value) >= 3 ? "text-paper" : "text-ink-2"}>{c.day}</span>
                            <span className="sr-only">
                                {c.future ? t("dayNotYet", { date: longDate(c.date) }) : t("dayAmount", { date: longDate(c.date), amount: formatMoney(c.value, currency, locale) })}
                            </span>
                        </li>
                    ),
                )}
            </ol>
            <div className="mt-3 flex items-center justify-end gap-1.5 text-[0.68rem] text-ink-3" aria-hidden>
                {t("less")}
                {[0, 1, 2, 3, 4].map((l) => <i key={l} className="h-2.5 w-2.5 rounded-[2px]" style={{ background: `var(--heat-${l})` }} />)}
                {t("more")}
            </div>
        </div>
    );
}

/**
 * Bütçe çubuğu: harcanan kısım mürekkep, limit aşımı eğik tarama.
 * İnce dikey çizgi dönemin ne kadarının geçtiğini gösterir; mürekkep çizgiyi geçtiyse harcama hızlı demektir.
 * Devreden aşım sınırı tükettiyse (sınır ≤ 0) aşılmış bütçe tam dolu çizilir.
 */
export function BudgetBar({ usage, progress, label }: { usage: ReturnType<typeof budgetUsage>; progress?: number; label: string }) {
    const t = useTranslations("common.charts");
    const { spent, limit, percent, exceeded } = usage;
    const ratio = limit > 0 ? Math.max(0, spent / limit) : exceeded ? 1 : 0;
    const scale = Math.max(1, ratio); // aşım varsa ölçek büyür, limit çizgisi sola kayar
    const filled = (Math.min(ratio, 1) / scale) * 100;
    const over = ratio > 1 ? ((ratio - 1) / scale) * 100 : 0;
    const limitAt = (1 / scale) * 100;
    const ahead = progress !== undefined && ratio <= 1 && ratio > progress + 0.05;

    return (
        <div
            role="progressbar"
            aria-label={label}
            aria-valuemin={0}
            aria-valuemax={100}
            aria-valuenow={Math.min(percent, 100)}
            aria-valuetext={t("budgetUsed", { percent })}
            className="relative h-3 rounded-[2px] bg-paper-2"
        >
            <div
                className={`absolute inset-y-0 left-0 rounded-l-[2px] ${exceeded ? "bg-danger" : ahead ? "bg-warn" : "bg-ink"}`}
                style={{ width: `${filled}%` }}
            />
            {over > 0 && <div className="hatch absolute inset-y-0 rounded-r-[2px]" style={{ left: `${limitAt}%`, width: `${over}%` }} />}
            {ratio > 1 && <div className="absolute -inset-y-1 w-[2px] bg-ink" style={{ left: `calc(${limitAt}% - 1px)` }} aria-hidden />}
            {progress !== undefined && (
                <div
                    className="absolute -top-1.5 -bottom-1.5 w-px border-l border-dashed border-accent"
                    style={{ left: `${(progress / scale) * 100}%` }}
                    title={t("monthElapsed")}
                    aria-hidden
                />
            )}
        </div>
    );
}
