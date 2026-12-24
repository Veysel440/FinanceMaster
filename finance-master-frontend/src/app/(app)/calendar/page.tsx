"use client";

import React, { useMemo, useState } from "react";
import Link from "next/link";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { useTranslations } from "next-intl";
import api, { unwrap } from "@/api/axios";
import type { CalendarDay, CalendarEvent, CalendarMonth } from "@/api/types";
import { compactMoney } from "@/components/Charts";
import { ErrorState, LoadingState } from "@/components/StateViews";
import { Amount, Button, PageHeader, Sheet, Tag } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi } from "@/hooks/useApi";
import { formatMoney, formatMonth, isoDate } from "@/utils/format";
import { fromMinor, sumMinor } from "@/utils/money";

const intlLocale = (locale: string) => (locale === "en" ? "en-US" : "tr-TR");

/** "2026-03" ± n ay */
function shiftMonth(month: string, n: number): string {
    const [y, m] = month.split("-").map(Number);
    const d = new Date(y, m - 1 + n, 1);
    return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
}

/** Pazartesiyle başlayan haftalara bölünmüş ay: ay dışındaki hücreler null. */
function monthGrid(month: string): (string | null)[][] {
    const [y, m] = month.split("-").map(Number);
    const first = new Date(y, m - 1, 1);
    const lead = (first.getDay() + 6) % 7;
    const count = new Date(y, m, 0).getDate();
    const cells: (string | null)[] = Array(lead).fill(null);
    for (let d = 1; d <= count; d++) cells.push(`${month}-${String(d).padStart(2, "0")}`);
    while (cells.length % 7 !== 0) cells.push(null);
    const weeks: (string | null)[][] = [];
    for (let i = 0; i < cells.length; i += 7) weeks.push(cells.slice(i, i + 7));
    return weeks;
}

/** Bakiyeyi değiştirecek plan türleri. Kart ödemesi ve beklenen alacak toplama girmez: harcamalar zaten sayılıyor, alacak kesin değil. */
const PLANNED_KINDS: CalendarEvent["kind"][] = ["recurring", "installment", "loan", "debt"];

const sum = (values: (string | null)[]) => fromMinor(sumMinor(values));

export default function CalendarPage() {
    const t = useTranslations("calendar");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const currency = user?.currency ?? "TRY";

    const today = isoDate(new Date());
    const [month, setMonth] = useState(today.slice(0, 7));
    const [selected, setSelected] = useState(today);

    const calendar = useApi(
        ["ledger", "calendar", month],
        async () => unwrap<CalendarMonth>(await api.get("/calendar", { params: { month } })),
        { keepPrevious: true },
    );

    const byDate = useMemo(() => {
        const days = new Map<string, CalendarDay[]>();
        const events = new Map<string, CalendarEvent[]>();
        for (const d of calendar.data?.days ?? []) days.set(d.date, [...(days.get(d.date) ?? []), d]);
        for (const e of calendar.data?.events ?? []) events.set(e.date, [...(events.get(e.date) ?? []), e]);
        return { days, events };
    }, [calendar.data]);

    const goTo = (next: string) => {
        setMonth(next);
        setSelected(next === today.slice(0, 7) ? today : `${next}-01`);
    };

    const weekdays = useMemo(() => {
        const fmt = new Intl.DateTimeFormat(intlLocale(locale), { weekday: "short" });
        return Array.from({ length: 7 }, (_, i) => fmt.format(new Date(2024, 0, 1 + i)));
    }, [locale]);

    const longDate = (date: string) =>
        new Intl.DateTimeFormat(intlLocale(locale), { weekday: "long", day: "numeric", month: "long" }).format(new Date(`${date}T00:00:00`));

    const data = calendar.data;
    const mainDays = (data?.days ?? []).filter((d) => d.currency === currency);
    const mainEvents = (data?.events ?? []).filter((e) => PLANNED_KINDS.includes(e.kind) && e.currency === currency && e.date >= today);
    const totals = {
        income: sum(mainDays.map((d) => d.income)),
        expense: sum(mainDays.map((d) => d.expense)),
        plannedIncome: sum(mainEvents.filter((e) => e.type === "income").map((e) => e.amount)),
        plannedExpense: sum(mainEvents.filter((e) => e.type === "expense").map((e) => e.amount)),
    };

    const monthNav = (
        <div className="flex items-center gap-1">
            <Button variant="quiet" onClick={() => goTo(shiftMonth(month, -1))} aria-label={t("nav.previous")} className="px-2">
                <ChevronLeft size={18} aria-hidden />
            </Button>
            <span className="min-w-[9.5rem] text-center font-serif text-lg font-semibold text-ink capitalize" aria-live="polite">
                {formatMonth(month, locale)}
            </span>
            <Button variant="quiet" onClick={() => goTo(shiftMonth(month, 1))} aria-label={t("nav.next")} className="px-2">
                <ChevronRight size={18} aria-hidden />
            </Button>
            {month !== today.slice(0, 7) && (
                <Button variant="link" onClick={() => goTo(today.slice(0, 7))} className="ml-1">{t("nav.today")}</Button>
            )}
        </div>
    );

    return (
        <div>
            <PageHeader title={t("title")} note={t("note")} action={monthNav} />

            {calendar.error && !data ? (
                <ErrorState message={t("error")} onRetry={() => calendar.reload()} />
            ) : !data ? (
                <LoadingState rows={6} />
            ) : (
                <>
                    <dl aria-label={t("summary.label", { month: formatMonth(month, locale) })} className="mb-5 grid grid-cols-2 gap-px overflow-hidden rounded-[4px] border border-rule bg-rule sm:grid-cols-4">
                        {([
                            ["income", totals.income, "text-income"],
                            ["expense", totals.expense, "text-ink"],
                            ["plannedIncome", totals.plannedIncome, "text-ink-2"],
                            ["plannedExpense", totals.plannedExpense, "text-ink-2"],
                        ] as const).map(([key, value, color]) => (
                            <div key={key} className="bg-sheet px-4 py-3">
                                <dt className="text-xs text-ink-3">{t(`summary.${key}`)}</dt>
                                <dd className={`figures mt-0.5 text-lg font-semibold ${color}`}>{formatMoney(value, currency, locale)}</dd>
                            </div>
                        ))}
                    </dl>

                    <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
                        <div className={calendar.fetching ? "opacity-70 transition-opacity" : "transition-opacity"}>
                            <table className="w-full table-fixed border-collapse" aria-label={t("grid.label", { month: formatMonth(month, locale) })}>
                                <thead>
                                    <tr>
                                        {weekdays.map((w) => (
                                            <th key={w} scope="col" className="pb-2 text-center text-[0.7rem] font-semibold tracking-wide text-ink-3 uppercase">{w}</th>
                                        ))}
                                    </tr>
                                </thead>
                                <tbody>
                                    {monthGrid(month).map((week, wi) => (
                                        <tr key={wi}>
                                            {week.map((date, di) => (
                                                <td key={date ?? `x${wi}-${di}`} className="border border-rule p-0 align-top">
                                                    {date ? (
                                                        <DayCell
                                                            date={date}
                                                            days={byDate.days.get(date) ?? []}
                                                            events={byDate.events.get(date) ?? []}
                                                            currency={currency}
                                                            locale={locale}
                                                            isToday={date === today}
                                                            isSelected={date === selected}
                                                            isPast={date < today}
                                                            onSelect={() => setSelected(date)}
                                                            label={longDate(date)}
                                                        />
                                                    ) : (
                                                        <div className="h-14 bg-paper-2/60 sm:h-28" />
                                                    )}
                                                </td>
                                            ))}
                                        </tr>
                                    ))}
                                </tbody>
                            </table>
                            <ul className="mt-3 flex flex-wrap gap-x-5 gap-y-1 text-xs text-ink-2" aria-hidden>
                                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rounded-full bg-income" />{t("legend.income")}</li>
                                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rounded-full bg-ink" />{t("legend.expense")}</li>
                                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rounded-full border-[1.5px] border-accent" />{t("legend.planned")}</li>
                                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rotate-45 bg-accent" />{t("legend.goal")}</li>
                                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-2 rounded-[1px] border-[1.5px] border-ink" />{t("legend.cardDue")}</li>
                            </ul>
                        </div>

                        {selected.startsWith(month) && (
                            <DayDetail
                                title={longDate(selected)}
                                days={byDate.days.get(selected) ?? []}
                                events={byDate.events.get(selected) ?? []}
                                locale={locale}
                            />
                        )}
                    </div>
                </>
            )}
        </div>
    );
}

function DayCell({
    date, days, events, currency, locale, isToday, isSelected, isPast, onSelect, label,
}: {
    date: string;
    days: CalendarDay[];
    events: CalendarEvent[];
    currency: string;
    locale: string;
    isToday: boolean;
    isSelected: boolean;
    isPast: boolean;
    onSelect: () => void;
    label: string;
}) {
    const t = useTranslations("calendar.grid");
    const main = days.find((d) => d.currency === currency);
    const income = Number(main?.income ?? 0);
    const expense = Number(main?.expense ?? 0);
    const hasIncome = days.some((d) => Number(d.income) > 0);
    const hasExpense = days.some((d) => Number(d.expense) > 0);
    const shown = events.slice(0, 2);

    const details = [
        ...days.flatMap((d) => [
            Number(d.income) > 0 && t("income", { amount: formatMoney(d.income, d.currency, locale) }),
            Number(d.expense) !== 0 && t(Number(d.expense) > 0 ? "expense" : "refund", { amount: formatMoney(Math.abs(Number(d.expense)), d.currency, locale) }),
        ]),
        events.length > 0 && t("events", { count: events.length }),
    ].filter(Boolean).join(", ") || t("nothing");

    return (
        <button
            type="button"
            onClick={onSelect}
            aria-pressed={isSelected}
            aria-label={t("dayLabel", { date: label, details })}
            className={
                "flex h-14 w-full flex-col items-stretch gap-0.5 p-1 text-left transition-colors sm:h-28 sm:p-1.5 " +
                (isSelected ? "bg-accent/8 outline-2 -outline-offset-2 outline-accent " : "hover:bg-paper-2 ") +
                (isPast && !isToday ? "text-ink-2" : "text-ink")
            }
        >
            <span className="flex items-center justify-center sm:justify-start">
                <span
                    className={
                        "figures inline-flex h-6 min-w-6 items-center justify-center rounded-full px-1 text-sm " +
                        (isToday ? "bg-accent font-semibold text-accent-ink" : "")
                    }
                >
                    {Number(date.slice(8))}
                </span>
            </span>

            {/* Dar ekran: yalnızca işaretler */}
            <span className="flex justify-center gap-1 sm:hidden" aria-hidden>
                {hasIncome && <i className="h-1.5 w-1.5 rounded-full bg-income" />}
                {hasExpense && <i className="h-1.5 w-1.5 rounded-full bg-ink" />}
                {events.some((e) => PLANNED_KINDS.includes(e.kind) || e.kind === "receivable") && <i className="h-1.5 w-1.5 rounded-full border border-accent" />}
                {events.some((e) => e.kind === "goal_deadline") && <i className="h-1.5 w-1.5 rotate-45 bg-accent" />}
                {events.some((e) => e.kind === "card_due") && <i className="h-1.5 w-1.5 rounded-[1px] border border-ink" />}
            </span>

            {/* Geniş ekran: tutarlar ve olaylar */}
            <span className="hidden min-w-0 flex-col gap-px sm:flex" aria-hidden>
                {income > 0 && <span className="figures truncate text-[0.72rem] text-income">+{compactMoney(income, locale)}</span>}
                {expense !== 0 && <span className="figures truncate text-[0.72rem] text-ink">{expense > 0 ? "−" : "+"}{compactMoney(Math.abs(expense), locale)}</span>}
                {shown.map((e, i) => (
                    <span
                        key={i}
                        className={
                            "truncate border-l-2 pl-1 text-[0.68rem] leading-tight " +
                            (e.kind === "goal_deadline"
                                ? "border-accent font-semibold text-accent"
                                : e.kind === "card_due"
                                    ? "border-ink font-semibold text-ink"
                                    : "border-dashed border-accent/70 text-ink-2")
                        }
                    >
                        {e.title}
                    </span>
                ))}
                {events.length > shown.length && (
                    <span className="text-[0.66rem] text-ink-3">{t("more", { count: events.length - shown.length })}</span>
                )}
            </span>
        </button>
    );
}

function DayDetail({ title, days, events, locale }: { title: string; days: CalendarDay[]; events: CalendarEvent[]; locale: string }) {
    const t = useTranslations("calendar.day");
    const empty = days.length === 0 && events.length === 0;

    return (
        <Sheet title={title} className="self-start xl:sticky xl:top-6" id="gun">
            <div className="px-4 py-3">
                {empty && <p className="text-sm text-ink-2">{t("empty")}</p>}

                {days.length > 0 && (
                    <section className="mb-4">
                        <h3 className="mb-2 text-xs font-semibold tracking-wide text-ink-3 uppercase">{t("actual")}</h3>
                        <dl className="space-y-1.5">
                            {days.flatMap((d) => [
                                Number(d.income) > 0 && (
                                    <div key={`${d.currency}-i`} className="flex items-baseline justify-between gap-3 text-sm">
                                        <dt className="text-ink-2">{t("income")}</dt>
                                        <dd><Amount value={d.income} currency={d.currency} locale={locale} kind="income" /></dd>
                                    </div>
                                ),
                                Number(d.expense) !== 0 && (
                                    <div key={`${d.currency}-e`} className="flex items-baseline justify-between gap-3 text-sm">
                                        <dt className="text-ink-2">{t(Number(d.expense) > 0 ? "expense" : "refund")}</dt>
                                        <dd><Amount value={d.expense} currency={d.currency} locale={locale} kind="expense" /></dd>
                                    </div>
                                ),
                            ])}
                        </dl>
                    </section>
                )}

                {events.length > 0 && (
                    <section>
                        <h3 className="mb-2 text-xs font-semibold tracking-wide text-ink-3 uppercase">{t("planned")}</h3>
                        <ul className="divide-y divide-rule">
                            {events.map((e, i) => (
                                <li key={i} className="flex items-start justify-between gap-3 py-2 text-sm">
                                    <div className="min-w-0">
                                        <p className="break-words text-ink">{e.title}</p>
                                        <p className="mt-0.5">
                                            {e.kind === "goal_deadline"
                                                ? <Tag tone="accent">{t("goalDeadline")}</Tag>
                                                : e.kind === "card_due"
                                                    ? <Tag tone="bad">{t("cardDue")}</Tag>
                                                    : <Tag>{t(e.kind)}</Tag>}
                                        </p>
                                    </div>
                                    {e.kind === "goal_deadline" ? (
                                        <span className="figures shrink-0 text-right text-xs text-ink-2">
                                            {Number(e.amount ?? 0) > 0
                                                ? t("remaining", { amount: formatMoney(e.amount ?? 0, e.currency, locale) })
                                                : t("goalDone")}
                                        </span>
                                    ) : (
                                        <Amount value={e.amount ?? 0} currency={e.currency} locale={locale} kind={e.type ?? undefined} className="shrink-0 text-ink-2" />
                                    )}
                                </li>
                            ))}
                        </ul>
                        <p className="mt-3 flex gap-4 text-xs">
                            {events.some((e) => e.kind === "recurring") && <Link href="/recurring" className="text-ink-2 underline decoration-rule-strong hover:text-ink">{t("manageRules")}</Link>}
                            {events.some((e) => e.kind === "goal_deadline") && <Link href="/goals" className="text-ink-2 underline decoration-rule-strong hover:text-ink">{t("seeGoals")}</Link>}
                            {events.some((e) => e.kind === "installment" || e.kind === "card_due") && <Link href="/cards" className="text-ink-2 underline decoration-rule-strong hover:text-ink">{t("seeCards")}</Link>}
                        </p>
                    </section>
                )}
            </div>
        </Sheet>
    );
}
