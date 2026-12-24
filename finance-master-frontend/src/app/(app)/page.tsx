"use client";

import React from "react";
import Link from "next/link";
import { ArrowRight, Plus } from "lucide-react";
import { useTranslations } from "next-intl";
import api, { unwrap } from "@/api/axios";
import type { Budget, Transaction } from "@/api/types";
import { BudgetBar, CategoryBars, MonthHeatmap, TrendChart } from "@/components/Charts";
import { useQuickEntry } from "@/components/QuickEntry";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { Amount, Sheet } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { breakdownRows, monthToDate, reportApi, trendRows } from "@/api/reports";
import { budgetPeriod, budgetUsage, periodProgress } from "@/utils/budget";
import { formatDate, formatDayRange, formatMoney, formatMonth, isoDate, trPercentPossessive } from "@/utils/format";
import { fromMinor, minorOf } from "@/utils/money";
import { isMoneyHidden } from "@/utils/privacy";

export default function Dashboard() {
    const t = useTranslations("dashboard");
    const tOnboarding = useTranslations("onboarding");
    const quickEntry = useQuickEntry();
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";
    const today = isoDate(new Date());
    const thisMonth = today.slice(0, 7);
    // Gelir, gider ve kategoriler bugüne kadardır; ayın ileri tarihli kayıtları katılmaz.
    const range = monthToDate();

    const { data, loading, error, reload } = useApi(["ledger", "dashboard", today], async () => {
        const [summary, trend, breakdown, daily, budgets, recent] = await Promise.all([
            reportApi.summary(range),
            reportApi.trend(12),
            reportApi.categoryBreakdown(range),
            reportApi.daily(),
            api.get("/budgets").then((r) => unwrap<Budget[]>(r)),
            api.get<{ data: Transaction[] }>("/transactions", { params: { page: 1 } }).then((r) => r.data.data),
        ]);
        return {
            summary,
            trend: trendRows(trend),
            breakdown: breakdownRows(breakdown),
            daily,
            budgets: budgets.filter((b) => periodProgress(budgetPeriod(b), today) !== undefined),
            recent: recent.slice(0, 6),
        };
    });

    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), currency, locale);
    const firstName = user?.name.split(" ")[0] ?? "";
    const dayOfMonth = new Date().getDate();
    const until = formatDayRange(range.start_date, range.end_date, locale);
    const bold = (chunks: React.ReactNode) => <strong className="font-semibold text-ink">{chunks}</strong>;

    return (
        <div className="settle">
            <header className="flex flex-wrap items-end justify-between gap-4 border-b border-ink pb-3">
                <h1 className="font-serif text-[2.25rem] leading-none font-semibold tracking-[-0.015em] sm:text-[3rem]">
                    {formatMonth(thisMonth, locale)}
                </h1>
                <button
                    type="button"
                    onClick={quickEntry.open}
                    aria-keyshortcuts="N"
                    className="hidden items-center gap-1.5 rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink transition-colors hover:bg-accent-hover sm:inline-flex"
                >
                    <Plus size={16} aria-hidden /> {t("newEntry")}
                </button>
            </header>

            {loading && <div className="mt-8"><LoadingState rows={6} /></div>}
            {error && <div className="mt-8"><ErrorState message={error} onRetry={reload} /></div>}

            {/* Hiç kaydı olmayan kullanıcıyı kuruluma davet et. */}
            {data && !loading && data.recent.length === 0 && (
                <aside className="mt-8 flex flex-wrap items-center gap-4 rounded-[4px] border border-accent/50 bg-accent-wash px-5 py-4">
                    <div className="min-w-0 flex-1">
                        <p className="font-serif text-lg font-semibold text-ink">{tOnboarding("banner.title")}</p>
                        <p className="text-sm text-ink-2">{tOnboarding("banner.body")}</p>
                    </div>
                    <Link href="/welcome" className="inline-flex items-center gap-1.5 rounded-[3px] bg-accent px-4 py-2 text-sm font-semibold text-accent-ink hover:bg-accent-hover">
                        {tOnboarding("banner.action")} <ArrowRight size={15} aria-hidden />
                    </Link>
                </aside>
            )}

            {data && !loading && (() => {
                const { income, expense } = data.summary;
                const [incomeMinor, expenseMinor, net] = [income, expense, data.summary.balance].map(minorOf);
                const top = data.breakdown[0];
                const exceeded = data.budgets.filter((b) => budgetUsage(b).exceeded);
                // Aşağı yuvarlanır: "%24,9" asla "%25" diye övülmez. Oran, gizlilik modunda tutar gibi gizlenir.
                const savingRate = incomeMinor > 0 && !isMoneyHidden() ? Math.floor((net * 100) / incomeMinor) : null;
                const budgetDays = data.budgets[0] && budgetPeriod(data.budgets[0]);

                return (
                    <>
                        {/* Aylık hikâye: çift çizgili net toplam ve tek cümle */}
                        <section aria-label={t("summary.ariaLabel")} className="mt-8 grid gap-8 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:gap-12">
                            <div>
                                <p className="text-sm text-ink-2">{firstName ? t("summary.monthNetNamed", { name: firstName, range: until }) : t("summary.monthNet", { range: until })}</p>
                                <p
                                    className={`figures mt-1 inline-block font-serif text-[3.25rem] leading-[1.05] font-semibold tracking-[-0.02em] sm:text-[4.5rem] ${net < 0 ? "text-danger" : "text-ink"}`}
                                >
                                    <span className="double-rule inline-block pb-1">{net < 0 ? "−" : ""}{money(fromMinor(net))}</span>
                                </p>
                                <p className="mt-5 max-w-[56ch] text-[1.05rem] leading-relaxed text-ink-2">
                                    {incomeMinor === 0 && expenseMinor === 0 ? (
                                        <>{t("story.empty")}</>
                                    ) : (
                                        <>
                                            {top
                                                ? t.rich("story.flowWithTop", { day: dayOfMonth, income: money(income), expense: money(expense), category: top.category, b: bold })
                                                : t.rich("story.flow", { day: dayOfMonth, income: money(income), expense: money(expense), b: bold })}
                                            {savingRate !== null && savingRate > 0 && <> {t("story.savingRate", { rate: savingRate, ratePossessive: trPercentPossessive(savingRate) })}</>}
                                            {exceeded.length > 0 && (
                                                <> <span className="font-semibold text-danger">{t("story.exceeded", { categories: exceeded.map((b) => b.category).join(", ") })}</span></>
                                            )}
                                        </>
                                    )}
                                </p>
                            </div>

                            <dl className="self-end text-[0.95rem]">
                                <div className="flex items-baseline justify-between gap-6 border-b border-rule py-2.5">
                                    <dt className="text-ink-2">{t("summary.income")}</dt>
                                    <dd><Amount value={income} kind="income" currency={currency} locale={locale} /></dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-6 border-b border-ink py-2.5">
                                    <dt className="text-ink-2">{t("summary.expense")}</dt>
                                    <dd><Amount value={expense} kind="expense" currency={currency} locale={locale} /></dd>
                                </div>
                                <div className="flex items-baseline justify-between gap-6 py-2.5">
                                    <dt className="font-semibold">{t("summary.net")}</dt>
                                    <dd className={`figures font-semibold ${net < 0 ? "text-danger" : ""}`}>{net < 0 ? "−" : ""}{money(fromMinor(net))}</dd>
                                </div>
                            </dl>
                        </section>

                        <div className="mt-10 grid gap-6 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.15fr)]">
                            <Sheet title={t("daily.title")} id="gunluk" aside={<span className="text-xs text-ink-3">{formatMonth(data.daily.month, locale)}</span>}>
                                <div className="p-4">
                                    <MonthHeatmap month={data.daily.month} days={data.daily.days} currency={currency} locale={locale} />
                                </div>
                            </Sheet>

                            <Sheet
                                title={t("budgets.title")}
                                id="butceler"
                                aside={
                                    <span className="flex flex-wrap items-baseline justify-end gap-x-3">
                                        {budgetDays && <span className="figures text-xs text-ink-3">{formatDayRange(budgetDays.start, budgetDays.end, locale)}</span>}
                                        <Link href="/budgets" className="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{t("budgets.all")} <ArrowRight size={14} aria-hidden /></Link>
                                    </span>
                                }
                            >
                                {data.budgets.length === 0 ? (
                                    <p className="p-4 text-sm text-ink-2">
                                        {t.rich("budgets.empty", {
                                            link: (c) => <Link href="/budgets" className="font-medium text-accent underline">{c}</Link>,
                                        })}
                                    </p>
                                ) : (
                                    <ul className="divide-y divide-rule">
                                        {data.budgets.map((b) => {
                                            const usage = budgetUsage(b);
                                            const inBudget = (minor: number) => formatMoney(fromMinor(minor), b.currency, locale);
                                            return (
                                                <li key={b.id} className="px-4 py-3.5">
                                                    <div className="mb-2 flex items-baseline justify-between gap-3 text-sm">
                                                        <span className="font-medium text-ink">{b.category ?? "-"}</span>
                                                        <span className="figures text-ink-2">
                                                            <span className={usage.exceeded ? "font-semibold text-danger" : "text-ink"}>{inBudget(usage.spent)}</span> / {inBudget(usage.limit)}
                                                        </span>
                                                    </div>
                                                    <BudgetBar usage={usage} progress={periodProgress(budgetPeriod(b), today)} label={t("budgets.usageLabel", { category: b.category ?? t("budgets.fallbackName") })} />
                                                </li>
                                            );
                                        })}
                                    </ul>
                                )}
                                <p className="flex items-center gap-2 border-t border-rule px-4 py-2.5 text-xs text-ink-3">
                                    <i className="h-3 w-px border-l border-dashed border-accent" aria-hidden />
                                    {t("budgets.legend")}
                                </p>
                            </Sheet>
                        </div>

                        <div className="mt-6 grid gap-6 lg:grid-cols-[minmax(0,1.15fr)_minmax(0,1fr)]">
                            <Sheet
                                title={t("recent.title")}
                                id="son"
                                aside={<Link href="/transactions" className="inline-flex items-center gap-1 text-sm text-ink-2 hover:text-ink">{t("recent.ledger")} <ArrowRight size={14} aria-hidden /></Link>}
                            >
                                {data.recent.length === 0 ? (
                                    <p className="p-4 text-sm text-ink-2">{t("recent.empty")}</p>
                                ) : (
                                    <ul className="margin-rule pl-3">
                                        {data.recent.map((t) => (
                                            <li key={t.id} className="flex items-baseline gap-3 border-b border-rule py-2.5 pr-4 pl-4 last:border-0">
                                                <span className="figures w-14 shrink-0 text-xs text-ink-3">{formatDate(t.date, locale).replace(/,? \d{4}$/, "")}</span>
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

                            <Sheet title={t("whereItWent.title")} id="nereye" aside={<span className="figures text-xs text-ink-3">{until}</span>}>
                                <div className="px-4 py-2">
                                    <CategoryBars rows={data.breakdown} currency={currency} locale={locale} limit={6} />
                                </div>
                            </Sheet>
                        </div>

                        <Sheet title={t("trend.title")} id="trend" className="mt-6">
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
