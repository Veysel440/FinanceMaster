"use client";

import React, { useMemo, useState } from "react";
import Link from "next/link";
import { TriangleAlert } from "lucide-react";
import { useTranslations } from "next-intl";
import api, { unwrap } from "@/api/axios";
import type { Forecast, ForecastPoint } from "@/api/types";
import { HiddenChart, compactMoney } from "@/components/Charts";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Amount, PageHeader, Sheet } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { formatMoney, isoDate } from "@/utils/format";
import { isMoneyHidden } from "@/utils/privacy";

const RANGES = [30, 60, 90] as const;
/** Günlük harcamanın hesaplandığı tam geçmiş (CashflowForecast::VARIABLE_MONTHS). */
const FULL_HISTORY = 3;

const intlLocale = (locale: string) => (locale === "en" ? "en-US" : "tr-TR");

const shortDate = (date: string, locale: string) =>
    new Intl.DateTimeFormat(intlLocale(locale), { day: "numeric", month: "short" }).format(new Date(`${date}T00:00:00`));

/** Seçim düğmeleri: defter kenarındaki sekmeler gibi bitişik. */
function Segmented<T extends string | number>({
    label, options, value, onChange, render,
}: {
    label: string;
    options: readonly T[];
    value: T;
    onChange: (v: T) => void;
    render: (v: T) => string;
}) {
    return (
        <div role="radiogroup" aria-label={label} className="inline-flex rounded-[3px] border border-rule-strong p-0.5">
            {options.map((o) => (
                <button
                    key={o}
                    type="button"
                    role="radio"
                    aria-checked={o === value}
                    onClick={() => onChange(o)}
                    className={
                        "figures rounded-[2px] px-3 py-1.5 text-sm transition-colors " +
                        (o === value ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:bg-paper-2 hover:text-ink")
                    }
                >
                    {render(o)}
                </button>
            ))}
        </div>
    );
}

export default function CashflowPage() {
    const t = useTranslations("cashflow");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const [days, setDays] = useState<(typeof RANGES)[number]>(30);
    const [picked, setPicked] = useState<string | null>(null);

    const forecast = useApi(
        ["ledger", "cashflow", days],
        async () => unwrap<Forecast[]>(await api.get("/cashflow/forecast", { params: { days } })),
        { keepPrevious: true },
    );

    const list = forecast.data ?? [];
    const current = list.find((f) => f.currency === picked) ?? list[0];

    const header = (
        <Segmented label={t("range.label")} options={RANGES} value={days} onChange={setDays} render={(d) => t("range.days", { days: d })} />
    );

    if (forecast.error && !forecast.data) {
        return (
            <div>
                <PageHeader title={t("title")} note={t("note")} action={header} />
                <ErrorState message={t("error")} onRetry={() => forecast.reload()} />
            </div>
        );
    }

    return (
        <div>
            <PageHeader title={t("title")} note={t("note")} action={header} />
            {!forecast.data ? (
                <LoadingState rows={5} />
            ) : !current ? (
                <EmptyState
                    title={t("empty.title")}
                    hint={t("empty.hint")}
                    action={<Link href="/accounts" className="text-sm font-semibold text-accent underline">{t("empty.action")}</Link>}
                />
            ) : (
                <div className={forecast.fetching ? "opacity-70 transition-opacity" : "transition-opacity"}>
                    {list.length > 1 && (
                        <div className="mb-4">
                            <Segmented
                                label={t("currency")}
                                options={list.map((f) => f.currency)}
                                value={current.currency}
                                onChange={setPicked}
                                render={(c) => c}
                            />
                        </div>
                    )}
                    <ForecastView forecast={current} locale={locale} />
                </div>
            )}
        </div>
    );
}

function ForecastView({ forecast: f, locale }: { forecast: Forecast; locale: string }) {
    const t = useTranslations("cashflow");
    const money = (v: string | number) => formatMoney(v, f.currency, locale);
    const lastDate = f.points[f.points.length - 1]?.date ?? "";
    const negative = Number(f.lowest.balance) < 0;
    const today = isoDate(new Date());

    return (
        <>
            {(!f.has_account || f.history_months < FULL_HISTORY) && (
                <p role="status" className="mb-5 rounded-[4px] border border-rule-strong bg-paper-2 px-4 py-3 text-sm text-ink-2">
                    {f.has_account
                        ? t("history.short", { count: f.history_months, full: FULL_HISTORY })
                        : t("noAccount", { currency: f.currency })}
                </p>
            )}
            {negative ? (
                <p role="alert" className="mb-5 flex items-start gap-2.5 rounded-[4px] border border-danger/50 bg-danger-wash px-4 py-3 text-sm text-danger">
                    <TriangleAlert size={18} aria-hidden className="mt-px shrink-0" />
                    {t("warning.negative", { date: shortDate(f.lowest.date, locale), amount: money(f.lowest.balance) })}
                </p>
            ) : null}

            <dl className="mb-5 grid grid-cols-2 gap-px overflow-hidden rounded-[4px] border border-rule bg-rule md:grid-cols-4 2xl:grid-cols-5">
                <div className="bg-sheet px-4 py-3">
                    <dt className="text-xs text-ink-3">{t("summary.start")}</dt>
                    <dd className="figures mt-0.5 text-lg font-semibold text-ink">{money(f.start_cash)}</dd>
                    {Number(f.start_cash) > Number(f.start_balance) && (
                        <dd className="figures text-xs text-ink-3">{t("summary.cardDebt", { amount: money(f.card_debt) })}</dd>
                    )}
                </div>
                <div className="bg-sheet px-4 py-3">
                    <dt className="text-xs text-ink-3">{t("summary.plannedIncome")}</dt>
                    <dd className="mt-0.5 text-lg font-semibold"><Amount value={f.planned_income} currency={f.currency} locale={locale} kind="income" /></dd>
                </div>
                <div className="bg-sheet px-4 py-3">
                    <dt className="text-xs text-ink-3">{t("summary.plannedExpense")}</dt>
                    <dd className="mt-0.5 text-lg font-semibold"><Amount value={f.planned_expense} currency={f.currency} locale={locale} kind="expense" /></dd>
                    <dd className="figures text-xs text-ink-3">{t("summary.expectedExpense", { amount: money(f.expected_expense) })}</dd>
                </div>
                <div className="bg-sheet px-4 py-3">
                    <dt className="text-xs text-ink-3">{t("summary.variable")}</dt>
                    <dd className="figures mt-0.5 text-lg font-semibold text-ink">{money(f.daily_variable.expected)}</dd>
                    <dd className="figures text-xs text-ink-3">{t("summary.variableRange", { low: money(f.daily_variable.low), high: money(f.daily_variable.high) })}</dd>
                    <dd className="text-xs text-ink-3">{t("history.used", { count: f.history_months })}</dd>
                </div>
                <div className="col-span-2 bg-paper-2 px-4 py-3 md:col-span-4 2xl:col-span-1">
                    <dt className="text-xs text-ink-3">{t("summary.end", { date: shortDate(lastDate, locale) })}</dt>
                    <dd className={`figures mt-0.5 text-xl font-semibold ${Number(f.end_balance.expected) < 0 ? "text-danger" : "text-ink"}`}>{money(f.end_balance.expected)}</dd>
                    <dd className="figures text-xs text-ink-3">{t("summary.endRange", { low: money(f.end_balance.low), high: money(f.end_balance.high) })}</dd>
                    {Number(f.card_debt_after) > 0 && (
                        <dd className="figures text-xs text-ink-3">{t("summary.cardAfter", { amount: money(f.card_debt_after), net: money(f.end_balance.after_cards) })}</dd>
                    )}
                </div>
            </dl>

            <Sheet
                title={t("chart.title")}
                className="mb-5"
            >
                <div className="px-4 pt-3 pb-3">
                    {!negative && (
                        <p className="figures mb-3 text-xs text-ink-2">
                            <i aria-hidden className="mr-1.5 inline-block h-2.5 w-2.5 rounded-full border-2 border-accent align-[-1px]" />
                            {t("warning.low", { date: shortDate(f.lowest.date, locale), amount: money(f.lowest.balance) })}
                        </p>
                    )}
                    {isMoneyHidden() ? <HiddenChart /> : <BalanceChart forecast={f} locale={locale} />}
                </div>
            </Sheet>

            {f.card_payments.length > 0 && (
                <Sheet title={t("cards.title")} className="mb-5">
                    <ul className="divide-y divide-rule">
                        {f.card_payments.map((p) => (
                            <li key={`${p.account_id}-${p.date}`} className="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                <span className="figures w-16 shrink-0 text-ink-3">{shortDate(p.date, locale)}</span>
                                <span className="min-w-0 flex-1 break-words text-ink">
                                    {p.title}
                                    {p.estimated && <span className="ml-2 text-xs text-ink-3">{t("cards.estimated")}</span>}
                                </span>
                                <Amount value={p.amount} currency={f.currency} locale={locale} kind="expense" className="shrink-0" />
                            </li>
                        ))}
                    </ul>
                </Sheet>
            )}

            <div className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_22rem]">
                <Sheet title={t("items.title")}>
                    {f.items.length === 0 ? (
                        <div className="px-4 py-4 text-sm text-ink-2">
                            <p>{t("items.empty")}</p>
                            <Link href="/recurring" className="mt-2 inline-block font-semibold text-accent underline">{t("items.emptyAction")}</Link>
                        </div>
                    ) : (
                        <ul className="divide-y divide-rule">
                            {f.items.map((i, idx) => (
                                <li key={idx} className="flex items-baseline gap-3 px-4 py-2.5 text-sm">
                                    <span className="figures w-16 shrink-0 text-ink-3">{shortDate(i.date, locale)}</span>
                                    <span className="min-w-0 flex-1 break-words text-ink">
                                        {i.title}
                                        {i.on_card && <span className="ml-2 text-xs text-ink-3">{t("items.onCard")}</span>}
                                        {i.date === today && <span className="ml-2 text-xs text-ink-3">{t("items.overdue")}</span>}
                                    </span>
                                    <Amount value={i.amount} currency={f.currency} locale={locale} kind={i.type} className="shrink-0" />
                                </li>
                            ))}
                        </ul>
                    )}
                </Sheet>

                <Sheet title={t("method.title")} className="self-start">
                    <div className="space-y-2 px-4 py-3 text-sm leading-relaxed text-ink-2">
                        <p>{t("method.body")}</p>
                        <p>{t("method.card")}</p>
                        <p className="text-ink-3">{t("method.irregular")}</p>
                    </div>
                </Sheet>
            </div>
        </>
    );
}

/**
 * Gün gün bakiye: beklenen çizgi (mürekkep), olası aralık (soluk vurgu bandı),
 * planlanan kalemler (çizgi üzerinde nokta), sıfır çizgisi (gerekirse).
 * Fareyle ya da dokunarak gün seçilir; aynı veri haftalık tablo olarak ekran okuyuculara verilir.
 */
function BalanceChart({ forecast: f, locale }: { forecast: Forecast; locale: string }) {
    const t = useTranslations("cashflow.chart");
    const [hover, setHover] = useState<number | null>(null);
    const W = 600;
    const H = 200;

    const series = useMemo(() => f.points.map((p: ForecastPoint) => ({
        date: p.date, expected: Number(p.expected), low: Number(p.low), high: Number(p.high),
    })), [f.points]);

    const n = series.length;
    let lo = Math.min(...series.map((p) => p.low));
    let hi = Math.max(...series.map((p) => p.high));
    if (lo > 0 && lo < hi * 0.35) lo = 0;
    const pad = (hi - lo || Math.abs(hi) || 1) * 0.08;
    lo -= pad;
    hi += pad;

    const x = (i: number) => (n <= 1 ? 0 : (i / (n - 1)) * W);
    const y = (v: number) => H - ((v - lo) / (hi - lo)) * H;
    const pct = (i: number) => (n <= 1 ? 0 : (i / (n - 1)) * 100);
    const ypct = (v: number) => (y(v) / H) * 100;

    const line = series.map((p, i) => `${i === 0 ? "M" : "L"}${x(i).toFixed(1)},${y(p.expected).toFixed(1)}`).join(" ");
    const band =
        series.map((p, i) => `${i === 0 ? "M" : "L"}${x(i).toFixed(1)},${y(p.low).toFixed(1)}`).join(" ") +
        " " +
        [...series].reverse().map((p, j) => `L${x(n - 1 - j).toFixed(1)},${y(p.high).toFixed(1)}`).join(" ") +
        " Z";

    const index = new Map(series.map((p, i) => [p.date, i]));
    const markers = f.items
        .map((item) => ({ item, i: index.get(item.date) }))
        .filter((m): m is { item: typeof m.item; i: number } => m.i !== undefined);
    const lowestIdx = index.get(f.lowest.date);
    const showZero = lo < 0 && hi > 0;
    const ticks = [hi - pad, (hi + lo) / 2, lo + pad];
    const xTicks = n > 2 ? [0, Math.floor((n - 1) / 2), n - 1] : [0];

    const pick = (clientX: number, el: HTMLElement) => {
        const r = el.getBoundingClientRect();
        const i = Math.round(((clientX - r.left) / r.width) * (n - 1));
        setHover(Math.max(0, Math.min(n - 1, i)));
    };

    const h = hover !== null ? series[hover] : null;
    const money = (v: number) => formatMoney(v, f.currency, locale);

    return (
        <figure>
            <div className="flex gap-3">
                <div className="figures flex h-56 flex-col justify-between pb-6 text-right text-[0.7rem] text-ink-3" aria-hidden>
                    {ticks.map((v, i) => <span key={i}>{compactMoney(v, locale)}</span>)}
                </div>
                <div className="min-w-0 flex-1">
                    <div
                        className="relative h-50 cursor-crosshair touch-pan-y"
                        aria-hidden
                        onMouseMove={(e) => pick(e.clientX, e.currentTarget)}
                        onMouseLeave={() => setHover(null)}
                        onTouchStart={(e) => pick(e.touches[0].clientX, e.currentTarget)}
                        onTouchMove={(e) => pick(e.touches[0].clientX, e.currentTarget)}
                    >
                        <svg viewBox={`0 0 ${W} ${H}`} preserveAspectRatio="none" className="absolute inset-0 h-full w-full overflow-visible">
                            {ticks.map((v, i) => (
                                <line key={i} x1={0} x2={W} y1={y(v)} y2={y(v)} className="stroke-rule" strokeWidth={1} vectorEffect="non-scaling-stroke" />
                            ))}
                            <path d={band} className="fill-accent/20" />
                            {showZero && (
                                <line x1={0} x2={W} y1={y(0)} y2={y(0)} className="stroke-danger" strokeWidth={1.25} strokeDasharray="5 4" vectorEffect="non-scaling-stroke" />
                            )}
                            <path d={line} fill="none" className="stroke-ink" strokeWidth={2} strokeLinejoin="round" vectorEffect="non-scaling-stroke" />
                        </svg>

                        {showZero && (
                            <span className="absolute right-0 -translate-y-full pb-0.5 text-[0.65rem] text-danger" style={{ top: `${ypct(0)}%` }}>{t("zero")}</span>
                        )}

                        {markers.map(({ item, i }, k) => (
                            <span
                                key={k}
                                className={
                                    "absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-sheet " +
                                    (item.type === "income" ? "bg-income" : "bg-ink")
                                }
                                style={{ left: `${pct(i)}%`, top: `${ypct(series[i].expected)}%` }}
                            />
                        ))}

                        {lowestIdx !== undefined && (
                            <span
                                className="absolute h-3.5 w-3.5 -translate-x-1/2 -translate-y-1/2 rounded-full border-2 border-accent bg-sheet"
                                style={{ left: `${pct(lowestIdx)}%`, top: `${ypct(series[lowestIdx].expected)}%` }}
                            />
                        )}

                        {h && hover !== null && (
                            <>
                                <span className="pointer-events-none absolute inset-y-0 w-px bg-ink-3/60" style={{ left: `${pct(hover)}%` }} />
                                <span
                                    className="pointer-events-none absolute h-2.5 w-2.5 -translate-x-1/2 -translate-y-1/2 rounded-full bg-accent"
                                    style={{ left: `${pct(hover)}%`, top: `${ypct(h.expected)}%` }}
                                />
                                <span
                                    className={
                                        "pointer-events-none absolute top-0 z-10 rounded-[3px] border border-rule-strong bg-sheet px-2.5 py-1.5 text-xs shadow-sm " +
                                        (hover > (n - 1) / 2 ? "-translate-x-[calc(100%+8px)]" : "translate-x-2")
                                    }
                                    style={{ left: `${pct(hover)}%` }}
                                >
                                    <span className="block text-ink-3">{shortDate(h.date, locale)}</span>
                                    <span className="figures block font-semibold text-ink">{money(h.expected)}</span>
                                    <span className="figures block text-ink-3">{t("tooltip", { low: money(h.low), high: money(h.high) })}</span>
                                </span>
                            </>
                        )}
                    </div>
                    <div className="figures relative mt-1.5 h-4 text-[0.68rem] text-ink-3" aria-hidden>
                        {xTicks.map((i, k) => (
                            <span
                                key={i}
                                className={"absolute " + (k === 0 ? "left-0" : k === xTicks.length - 1 ? "right-0" : "-translate-x-1/2")}
                                style={k > 0 && k < xTicks.length - 1 ? { left: `${pct(i)}%` } : undefined}
                            >
                                {i === 0 ? t("today") : shortDate(series[i].date, locale)}
                            </span>
                        ))}
                    </div>
                </div>
            </div>
            <figcaption className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-ink-2" aria-hidden>
                <span className="inline-flex items-center gap-1.5"><i className="h-0.5 w-4 bg-ink" /> {t("expected")}</span>
                <span className="inline-flex items-center gap-1.5"><i className="h-2.5 w-4 rounded-[1px] bg-accent/25" /> {t("band")}</span>
                <span className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rounded-full bg-income" /><i className="-ml-1 h-2 w-2 rounded-full bg-ink" /> {t("planned")}</span>
            </figcaption>
            {/* sr-only tabloda genişliği sınırlamaz, dar ekranda sayfa kayar; sarmalayıcıda sınırlar. */}
            <div className="sr-only">
                <table>
                    <caption>{t("caption")}</caption>
                    <thead><tr><th>{t("date")}</th><th>{t("expected")}</th><th>{t("low")}</th><th>{t("high")}</th></tr></thead>
                    <tbody>
                        {series.filter((_, i) => i % 7 === 0 || i === n - 1).map((p) => (
                            <tr key={p.date}>
                                <th scope="row">{shortDate(p.date, locale)}</th>
                                <td>{money(p.expected)}</td>
                                <td>{money(p.low)}</td>
                                <td>{money(p.high)}</td>
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
        </figure>
    );
}
