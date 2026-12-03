"use client";

import React from "react";
import Link from "next/link";
import { ArrowRight, Plus } from "lucide-react";
import api, { unwrap } from "@/api/axios";
import type { Budget, Transaction } from "@/api/types";
import { BudgetBar, CategoryBars, MonthHeatmap, TrendChart } from "@/components/Charts";
import { NEW_ENTRY_HREF } from "@/components/Navbar";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { Amount, Sheet } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { breakdownRows, reportApi, trendRows } from "@/api/reports";
import { formatDate, formatMoney, formatMonth, isoDate } from "@/utils/format";

/** Ayın ne kadarının geçtiği (0–1). */
function monthProgress(now = new Date()) {
    const days = new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
    return now.getDate() / days;
}

export default function Dashboard() {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";
    const thisMonth = isoDate(new Date()).slice(0, 7);

    const { data, loading, error, reload } = useApi(["ledger", "dashboard", thisMonth], async () => {
        const [summary, trend, breakdown, daily, budgets, recent] = await Promise.all([
            reportApi.summary("monthly"),
            reportApi.trend(12),
            reportApi.categoryBreakdown("monthly"),
            reportApi.daily(),
            api.get("/budgets").then((r) => unwrap<Budget[]>(r)),
            api.get<{ data: Transaction[] }>("/transactions", { params: { page: 1 } }).then((r) => r.data.data),
        ]);
        return {
            summary,
            trend: trendRows(trend),
            breakdown: breakdownRows(breakdown),
            daily,
            budgets: budgets.filter((b) => b.month.slice(0, 7) === thisMonth),
            recent: recent.slice(0, 6),
        };
    });

    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), currency, locale);
    const firstName = user?.name.split(" ")[0] ?? "";
    const progress = monthProgress();
    const dayOfMonth = new Date().getDate();

    return (
        <div className="settle">
            <header className="flex flex-wrap items-end justify-between gap-4 border-b border-ink pb-3">
                <h1 className="font-serif text-[2.25rem] leading-none font-semibold tracking-[-0.015em] sm:text-[3rem]">
                    {formatMonth(thisMonth, locale)}
                </h1>
                <Link
                    href={NEW_ENTRY_HREF}
                    className="hidden items-center gap-1.5 rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition-colors hover:bg-accent-hover sm:inline-flex"
                >
                    <Plus size={16} aria-hidden /> Yeni kayıt
                </Link>
            </header>

            {loading && <div className="mt-8"><LoadingState rows={6} /></div>}
            {error && <div className="mt-8"><ErrorState message={error} onRetry={reload} /></div>}

            {data && !loading && (() => {
                const income = Number(data.summary.income);
                const expense = Number(data.summary.expense);
                const net = Number(data.summary.balance);
                const top = data.breakdown[0];
                const exceeded = data.budgets.filter((b) => b.status?.status === "exceeded");
                const savingRate = income > 0 ? Math.round((net / income) * 100) : null;

                return (
                    <>
                        {/* Aylık hikâye: çift çizgili net toplam ve tek cümle */}
                        <section aria-label="Bu ayın özeti" className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:gap-12">
                            <div>
                                <p className="text-sm text-ink-2">{firstName ? `${firstName}, bu ay elinde kalan` : "Bu ay elinde kalan"}</p>
                                <p
                                    className={`figures mt-1 inline-block font-serif text-[3.25rem] leading-[1.05] font-semibold tracking-[-0.02em] sm:text-[4.5rem] ${net < 0 ? "text-danger" : "text-ink"}`}
                                >
                                    <span className="double-rule inline-block pb-1">{net < 0 ? "−" : ""}{money(net)}</span>
                                </p>
                                <p className="mt-5 max-w-[56ch] text-[1.05rem] leading-relaxed text-ink-2">
                                    {income === 0 && expense === 0 ? (
                                        <>Bu ay henüz kayıt yok. İlk gelirini ya da giderini yazınca hikâye burada oluşur.</>
                                    ) : (
                                        <>
                                            Ayın {dayOfMonth}. günündesin. <strong className="font-semibold text-ink">{money(income)}</strong> girdi,{" "}
                                            <strong className="font-semibold text-ink">{money(expense)}</strong> çıktı
                                            {top ? <>; en büyük kalem <strong className="font-semibold text-ink">{top.category}</strong></> : null}.
                                            {savingRate !== null && savingRate > 0 && <> Gelirinin %{savingRate}&apos;i şimdilik cebinde.</>}
                                            {exceeded.length > 0 && (
                                                <> <span className="font-semibold text-danger">{exceeded.map((b) => b.category).join(", ")} bütçesi aşıldı.</span></>
                                            )}
                                        </>
                                    )}
                                </p>
                            </div>

                            <dl className="self-end text-[0.95rem]">
                                <div className="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                                    <dt className="text-ink-2">Gelir</dt>
                                    <dd><Amount value={income} kind="income" currency={currency} locale={locale} /></dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-6 border-b border-ink py-2.5">
                                    <dt className="text-ink-2">Gider</dt>
                                    <dd><Amount value={expense} kind="expense" currency={currency} locale={locale} /></dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-6 py-2.5">
                                    <dt className="font-semibold">Net</dt>
                                    <dd className={`figures font-semibold ${net < 0 ? "text-danger" : ""}`}>{net < 0 ? "−" : ""}{money(net)}</dd>
                                </div>
                            </dl>
                        </section>

                        <div className="mt-10 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
                            <Sheet title="Günlük harcama" id="gunluk" aside={<span className="text-xs text-ink-3">{formatMonth(data.daily.month, locale)}</span>}>
                                <div className="p-4">
                                    <MonthHeatmap month={data.daily.month} days={data.daily.days} currency={currency} locale={locale} />
                                </div>
                            </Sheet>

                            <Sheet
                                title="Bütçeler"
                                id="butceler"
                                aside={<Link href="/budgets" className="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">Tümü <ArrowRight size={14} aria-hidden /></Link>}
                            >
                                {data.budgets.length === 0 ? (
                                    <p className="p-4 text-sm text-ink-2">
                                        Bu ay için bütçe yok. <Link href="/budgets" className="font-medium text-accent underline">Bir kategori için sınır koy</Link>; yaklaşınca haber veririz.
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-rule">
                                        {data.budgets.map((b) => {
                                            const limit = Number(b.amount);
                                            const spent = Number(b.status?.spent ?? 0);
                                            const over = spent > limit;
                                            return (
                                                <li key={b.id} className="px-4 py-3.5">
                                                    <div className="mb-2 flex items-baseline justify-between gap-3 text-sm">
                                                        <span className="font-medium text-ink">{b.category ?? "-"}</span>
                                                        <span className="figures text-ink-2">
                                                            <span className={over ? "font-semibold text-danger" : "text-ink"}>{money(spent)}</span> / {money(limit)}
                                                        </span>
                                                    </div>
                                                    <BudgetBar spent={spent} limit={limit} monthProgress={progress} label={`${b.category ?? "Bütçe"} kullanımı`} />
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                                <p className="flex items-center gap-2 border-t border-rule px-4 py-2.5 text-xs text-ink-3">
                                    <i className="h-3 w-px border-l border-dashed border-accent" aria-hidden />
                                    Kesik çizgi: ayın geçen kısmı. Mürekkep çizgiyi geçtiyse harcama hızlı gidiyor.
                                </p>
                            </Sheet>
                        </div>

                        <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
                            <Sheet
                                title="Son kayıtlar"
                                id="son"
                                aside={<Link href="/transactions" className="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">Defter <ArrowRight size={14} aria-hidden /></Link>}
                            >
                                {data.recent.length === 0 ? (
                                    <p className="p-4 text-sm text-ink-2">Henüz kayıt yok.</p>
                                ) : (
                                    <ul className="margin-rule pl-3">
                                        {data.recent.map((t) => (
                                            <li key={t.id} className="flex items-baseline gap-3 border-b border-rule py-2.5 pr-4 pl-4 last:border-0">
                                                <span className="figures w-14 shrink-0 text-xs text-ink-3">{formatDate(t.date, locale).replace(/ \d{4}$/, "")}</span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-sm text-ink">{t.description || t.category || "-"}</span>
                                                    {t.description && <span className="block truncate text-xs text-ink-3">{t.category}</span>}
                                                </span>
                                                <Amount value={t.amount} kind={t.type} currency={t.currency} locale={locale} className="text-sm" />
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Sheet>

                            <Sheet title="Nereye gitti" id="nereye" aside={<span className="text-xs text-ink-3">Bu ay</span>}>
                                <div className="px-4 py-2">
                                    <CategoryBars rows={data.breakdown} currency={currency} locale={locale} limit={6} />
                                </div>
                            </Sheet>
                        </div>

                        <Sheet title="Son 12 ay" id="trend" className="mt-6">
                            <div className="p-4">
                                <TrendChart rows={data.trend} currency={currency} locale={locale} />
                            </div>
                        </Sheet>
                    </>
                );
            })()}
        </div>
    );
}
