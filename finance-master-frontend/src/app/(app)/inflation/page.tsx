"use client";

import React, { useState } from "react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { InflationBudgetSuggestion, InflationGroup, InflationProfile } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Tag, fieldClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, formatMonth } from "@/utils/format";

const GROUPS = [
    "general", "food", "alcohol_tobacco", "clothing", "housing", "furnishing", "health",
    "transport", "communication", "recreation", "education", "restaurants", "insurance_finance", "personal_care",
] as const;

const intl = (locale: string) => (locale === "en" ? "en-US" : "tr-TR");

/** 42.576 → "42,6" (tr) / "42.6" (en) */
const pct = (value: number, locale: string, digits = 1) =>
    new Intl.NumberFormat(intl(locale), { minimumFractionDigits: digits, maximumFractionDigits: digits }).format(value);

/**
 * Aylık enflasyon: her ay için yan yana iki sütun (senin sepetin vurgu
 * rengiyle, resmî TÜFE mürekkeple). Ekran okuyucular için aynı veri tablo
 * olarak da verilir.
 */
function MonthlyChart({ rows, locale }: { rows: InflationProfile["series"]; locale: string }) {
    const t = useTranslations("inflation.chart");
    const max = Math.max(...rows.flatMap((r) => [r.personal, r.official]), 0.5);
    const short = (m: string) => {
        const [y, mo] = m.split("-").map(Number);
        return new Intl.DateTimeFormat(intl(locale), { month: "short" }).format(new Date(y, mo - 1, 1));
    };
    const height = (v: number) => `${(Math.max(v, 0) / max) * 100}%`;

    return (
        <figure>
            <div className="flex gap-3" aria-hidden>
                <div className="figures flex h-44 flex-col justify-between pb-6 text-right text-[0.7rem] text-ink-3">
                    {[1, 0.5, 0].map((k) => <span key={k}>%{pct(max * k, locale)}</span>)}
                </div>
                <div className="relative flex-1">
                    <div className="absolute inset-x-0 top-0 bottom-6 flex flex-col justify-between">
                        {[1, 0.5, 0].map((k) => <div key={k} className="border-t border-rule" />)}
                    </div>
                    <div className="relative flex h-44 items-end gap-1 sm:gap-2">
                        {rows.map((r) => (
                            <div key={r.period} className="flex h-full min-w-0 flex-1 flex-col justify-end">
                                <div className="flex flex-1 items-end justify-center gap-[3px]">
                                    <div className="w-full max-w-3 rounded-t-[1px] bg-accent" style={{ height: height(r.personal) }}
                                        title={t("bar", { month: formatMonth(r.period, locale), who: t("personal"), value: pct(r.personal, locale, 2) })} />
                                    <div className="w-full max-w-3 rounded-t-[1px] bg-ink/70" style={{ height: height(r.official) }}
                                        title={t("bar", { month: formatMonth(r.period, locale), who: t("official"), value: pct(r.official, locale, 2) })} />
                                </div>
                                <div className="h-6 truncate pt-1.5 text-center text-[0.68rem] text-ink-3">{short(r.period)}</div>
                            </div>
                        ))}
                    </div>
                </div>
            </div>
            <figcaption className="mt-3 flex gap-5 text-xs text-ink-2" aria-hidden>
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-[1px] bg-accent" /> {t("personal")}</span>
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-2.5 rounded-[1px] bg-ink/70" /> {t("official")}</span>
            </figcaption>
            <table className="sr-only">
                <caption>{t("caption")}</caption>
                <thead><tr><th>{t("month")}</th><th>{t("personal")}</th><th>{t("official")}</th></tr></thead>
                <tbody>
                    {rows.map((r) => (
                        <tr key={r.period}>
                            <th scope="row">{formatMonth(r.period, locale)}</th>
                            <td>%{pct(r.personal, locale, 2)}</td>
                            <td>%{pct(r.official, locale, 2)}</td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </figure>
    );
}

function Section({ title, note, children }: { title: string; note?: string; children: React.ReactNode }) {
    return (
        <section className="border-t border-rule-strong pt-5">
            <h2 className="font-serif text-xl font-semibold text-ink">{title}</h2>
            {note && <p className="mt-1 max-w-2xl text-sm text-ink-3">{note}</p>}
            <div className="mt-4">{children}</div>
        </section>
    );
}

export default function InflationPage() {
    const t = useTranslations("inflation");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const invalidate = useInvalidate();
    const profile = useApi(["ledger", "inflation"], async () => unwrap<InflationProfile>(await api.get("/inflation")));
    const [busy, setBusy] = useState<string | null>(null);

    const data = profile.data;
    const currency = data?.currency ?? user?.currency ?? "TRY";
    const money = (v: string | number) => formatMoney(v, currency, locale);
    const groupName = (g: string) => t(`groups.${g as (typeof GROUPS)[number]}`);

    const changeGroup = async (categoryId: number, category: string, group: string) => {
        setBusy(`c${categoryId}`);
        try {
            await api.put(`/inflation/categories/${categoryId}`, { cpi_group: group });
            toast.success(t("basket.saved", { category, group: groupName(group) }));
            await profile.reload();
        } catch (err) {
            toast.error(errorMessage(err, t("basket.saveFailed")));
        } finally {
            setBusy(null);
        }
    };

    const applyBudget = async (b: InflationBudgetSuggestion) => {
        setBusy(`b${b.budget_id}`);
        try {
            await api.post("/budgets", { category_id: b.category_id, amount: Number(b.suggested), month: b.month });
            toast.success(t("budgets.applied", { category: b.category, month: formatMonth(b.month, locale), amount: money(b.suggested) }));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("budgets.applyFailed")));
        } finally {
            setBusy(null);
        }
    };

    return (
        <div className="space-y-8">
            <PageHeader title={t("title")} note={t("note")} />

            {profile.loading && <LoadingState rows={5} />}
            {profile.error && <ErrorState message={profile.error} onRetry={profile.reload} />}
            {data && data.status === "no_data" && <EmptyState title={t("noData.title")} hint={t("noData.hint")} />}

            {data && data.status !== "no_data" && data.official && data.period && data.from && (
                <>
                    <section aria-labelledby="enflasyon-ozet">
                        <p id="enflasyon-ozet" className="text-xs uppercase tracking-[0.12em] text-ink-3">
                            {t("window", { from: formatMonth(data.from, locale), to: formatMonth(data.period, locale), months: data.months })}
                        </p>
                        <div className="mt-3 grid gap-6 sm:grid-cols-2">
                            {data.personal && (
                                <div className="border-l-4 border-accent pl-4">
                                    <p className="text-sm font-semibold text-ink-2">{t("headline.personal")}</p>
                                    <p className="figures font-serif text-5xl font-semibold text-accent">%{pct(data.personal.change, locale)}</p>
                                    {data.months < 12 && <p className="text-xs text-ink-3">{t("headline.annualized", { value: pct(data.personal.annualized, locale) })}</p>}
                                </div>
                            )}
                            <div className="border-l-4 border-ink/40 pl-4">
                                <p className="text-sm font-semibold text-ink-2">{t("headline.official")}</p>
                                <p className="figures font-serif text-5xl font-semibold text-ink">%{pct(data.official.change, locale)}</p>
                                {data.months < 12 && <p className="text-xs text-ink-3">{t("headline.annualized", { value: pct(data.official.annualized, locale) })}</p>}
                            </div>
                        </div>
                        {data.personal && (() => {
                            const diff = data.personal.change - data.official.change;
                            const key = Math.abs(diff) < 0.05 ? "same" : diff > 0 ? "higher" : "lower";
                            return <p className="mt-4 max-w-2xl text-[0.95rem] text-ink-2">{t(`headline.${key}`, { points: pct(Math.abs(diff), locale) })}</p>;
                        })()}
                    </section>

                    {data.status === "insufficient" && (
                        <EmptyState title={t("insufficient.title")} hint={t("insufficient.hint", { min: 3, months: data.expense_months ?? 0 })} />
                    )}

                    {data.status === "ok" && (
                        <>
                            <Section title={t("chart.title")}>
                                <MonthlyChart rows={data.series} locale={locale} />
                            </Section>

                            <Section title={t("basket.title")} note={t("basket.note")}>
                                <ul className="divide-y divide-rule">
                                    {data.groups.map((g: InflationGroup) => (
                                        <li key={g.group} className="py-3">
                                            <div className="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 gap-y-1 sm:grid-cols-[minmax(0,1fr)_5rem_6rem_7rem]">
                                                <span className="font-semibold text-ink">{groupName(g.group)}</span>
                                                <span className="figures text-right text-sm text-ink-2 sm:order-none">{t("basket.weight")} %{pct(g.weight, locale)}</span>
                                                <span className="figures text-sm text-ink-3 sm:text-right">{t("basket.change")} %{pct(g.change, locale)}</span>
                                                <span className="figures text-right text-sm font-semibold text-accent">{t("basket.points", { value: pct(g.contribution, locale) })}</span>
                                            </div>
                                            <div className="mt-1.5 h-1.5 bg-rule" aria-hidden>
                                                <div className="h-full bg-accent/70" style={{ width: `${Math.min(100, g.weight)}%` }} />
                                            </div>
                                            <ul className="mt-2 space-y-1.5">
                                                {g.categories.map((c) => (
                                                    <li key={c.id ?? "none"} className="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
                                                        <span className="w-full min-w-0 truncate text-ink-2 sm:w-auto sm:flex-1">
                                                            {c.name ?? t("basket.uncategorized")}{" "}
                                                            <span className="figures text-ink-3">· {money(c.spend)}</span>
                                                            {!c.chosen && <span className="ml-2 text-xs text-ink-3">({t("basket.guessed")})</span>}
                                                        </span>
                                                        {c.id !== null && (
                                                            <select
                                                                value={g.group}
                                                                disabled={busy === `c${c.id}`}
                                                                onChange={(e) => changeGroup(c.id as number, c.name ?? "", e.target.value)}
                                                                aria-label={t("basket.groupFor", { category: c.name ?? "" })}
                                                                className={`${fieldClass} !mt-0 w-full py-1 text-xs sm:w-auto sm:max-w-[16rem]`}
                                                            >
                                                                {GROUPS.map((key) => <option key={key} value={key}>{groupName(key)}</option>)}
                                                            </select>
                                                        )}
                                                    </li>
                                                ))}
                                            </ul>
                                        </li>
                                    ))}
                                </ul>
                            </Section>

                            {data.purchasing && (
                                <Section title={t("purchasing.title")}>
                                    <p className="max-w-2xl text-[0.95rem] text-ink">
                                        {t("purchasing.value", { value: new Intl.NumberFormat(intl(locale), { maximumFractionDigits: 0 }).format(data.purchasing.value_of_1000) })}
                                    </p>
                                    <div className="mt-4 grid gap-6 sm:grid-cols-2">
                                        <div>
                                            <p className="text-sm font-semibold text-ink-2">{t("purchasing.income")}</p>
                                            {data.purchasing.income_change ? (
                                                <>
                                                    <p className="figures mt-1 text-sm text-ink-2">{t("purchasing.incomeNominal", { value: pct(data.purchasing.income_change.nominal, locale) })}</p>
                                                    <p className={`figures font-serif text-2xl font-semibold ${data.purchasing.income_change.real < 0 ? "text-expense" : "text-income"}`}>
                                                        {t("purchasing.incomeReal", { value: pct(data.purchasing.income_change.real, locale) })}
                                                    </p>
                                                    <p className="mt-1 text-xs text-ink-3">{t("purchasing.incomeHint")}</p>
                                                </>
                                            ) : (
                                                <p className="mt-1 text-sm text-ink-3">{t("purchasing.incomeMissing")}</p>
                                            )}
                                        </div>
                                        <table className="figures w-full text-sm">
                                            <caption className="mb-1 text-left text-sm font-semibold text-ink-2">{t("purchasing.spending")}</caption>
                                            <thead className="text-xs text-ink-3">
                                                <tr><th className="text-left font-normal" /><th className="text-right font-normal">{t("purchasing.nominal")}</th><th className="text-right font-normal">{t("purchasing.real")}</th></tr>
                                            </thead>
                                            <tbody>
                                                {data.purchasing.months.slice(-4).map((m) => (
                                                    <tr key={m.period} className="border-t border-rule">
                                                        <th scope="row" className="py-1 text-left font-normal text-ink-2">{formatMonth(m.period, locale)}</th>
                                                        <td className="text-right text-ink">{money(m.expense)}</td>
                                                        <td className="text-right text-ink-3">{money(m.expense_real)}</td>
                                                    </tr>
                                                ))}
                                            </tbody>
                                        </table>
                                    </div>
                                </Section>
                            )}
                        </>
                    )}

                    {data.plans && (
                        <>
                            <Section title={t("goals.title")} note={t("goals.note", { rate: pct(data.plans.expected_annual, locale) })}>
                                {data.plans.goals.length === 0 ? (
                                    <p className="text-sm text-ink-3">{t("goals.empty")}</p>
                                ) : (
                                    <ul className="divide-y divide-rule">
                                        {data.plans.goals.map((g) => (
                                            <li key={g.id} className="grid gap-x-6 gap-y-1 py-3 sm:grid-cols-[minmax(0,1fr)_9rem_9rem_10rem]">
                                                <div className="min-w-0">
                                                    <p className="truncate font-semibold text-ink">{g.title}</p>
                                                    <p className="text-xs text-ink-3">{formatDate(g.end_date, locale)} · {t("goals.left", { months: g.months_left })}</p>
                                                </div>
                                                <p className="figures text-sm"><span className="block text-xs text-ink-3">{t("goals.target")}</span>{money(g.target)}</p>
                                                <p className="figures text-sm font-semibold text-accent"><span className="block text-xs font-normal text-ink-3">{t("goals.inflated")}</span>{money(g.inflated_target)}</p>
                                                <p className="figures text-sm"><span className="block text-xs text-ink-3">{t("goals.monthly")}</span>{money(g.monthly_inflated)}
                                                    <span className="block text-xs text-ink-3">{t("goals.monthlyPlain", { amount: money(g.monthly) })}</span></p>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Section>

                            <Section title={t("budgets.title")} note={data.plans.budgets.length > 0 ? t("budgets.note") : undefined}>
                                {data.plans.budgets.length === 0 ? (
                                    <p className="text-sm text-ink-3">{t("budgets.empty")}</p>
                                ) : (
                                    <ul className="divide-y divide-rule">
                                        {data.plans.budgets.map((b) => (
                                            <li key={b.budget_id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                                                <div className="w-full min-w-0 sm:w-auto sm:flex-1">
                                                    <p className="font-semibold text-ink">{b.category}</p>
                                                    <p className="text-xs text-ink-3">{groupName(b.group)} · <Tag>{t("budgets.rate", { value: pct(b.monthly_rate, locale, 2) })}</Tag></p>
                                                </div>
                                                <p className="figures flex-1 text-sm text-ink-2 sm:flex-none">{money(b.limit)} → <span className="font-semibold text-ink">{money(b.suggested)}</span></p>
                                                <Button variant="quiet" disabled={busy === `b${b.budget_id}`} onClick={() => applyBudget(b)}>{t("budgets.apply")}</Button>
                                            </li>
                                        ))}
                                    </ul>
                                )}
                            </Section>
                        </>
                    )}
                </>
            )}
        </div>
    );
}
