"use client";

import React, { useMemo, useRef, useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { CardOverview, CardsData, Category, InstallmentPlan } from "@/api/types";
import { compactMoney } from "@/components/Charts";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, formatMonth, isoDate } from "@/utils/format";
import { normalizeAmountInput } from "@/utils/amountInput";

/** Arka uç tutarları kuruş (alt birim) olarak verir; ekranda birim tutar gösterilir. */
const unit = (minor: number) => minor / 100;

/** "1250,50" ya da "1250.5" → kuruş; geçersizse null. Kayan nokta kullanılmaz. */
function toMinor(text: string): number | null {
    const m = normalizeAmountInput(text).match(/^(\d+)(?:\.(\d{1,2}))?$/);
    if (!m) return null;
    return Number(m[1]) * 100 + Number((m[2] ?? "0").padEnd(2, "0"));
}

/** Arka uçla aynı bölüşüm: bölünemeyen kuruşlar ilk taksite. */
function split(totalMinor: number, count: number) {
    const base = Math.floor(totalMinor / count);
    return { first: base + (totalMinor - base * count), rest: base };
}

const COUNTS = [2, 3, 4, 5, 6, 8, 9, 10, 12, 15, 18, 24, 36];

const emptyForm = () => ({
    account_id: "", category_id: "", amount: "", installment_count: "6",
    purchase_date: isoDate(new Date()), description: "", already_charged: "",
});

export default function CardsPage() {
    const t = useTranslations("cards");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const mainCurrency = user?.currency ?? "TRY";

    const overview = useApi(["ledger", "cards"], async () => unwrap<CardsData>(await api.get("/cards")));
    const plans = useApi(["ledger", "installment-plans"], async () => unwrap<InstallmentPlan[]>(await api.get("/installment-plans")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const invalidate = useInvalidate();

    const cards = overview.data?.cards ?? [];
    const byCard = useMemo(() => {
        const map = new Map<number, InstallmentPlan[]>();
        for (const p of plans.data ?? []) map.set(p.account_id, [...(map.get(p.account_id) ?? []), p]);
        return map;
    }, [plans.data]);

    const act = async (plan: InstallmentPlan, action: "close" | "cancel" | "delete") => {
        const title = plan.description || plan.category || "";
        if (!window.confirm(t(`confirm.${action}`, { name: title }))) return;
        try {
            if (action === "delete") await api.delete(`/installment-plans/${plan.id}`);
            else await api.post(`/installment-plans/${plan.id}/${action}`);
            toast.success(t(`toast.${action}`));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.failed")));
        }
    };

    const loading = overview.loading || plans.loading;
    const error = overview.error ?? plans.error;

    return (
        <div className="settle">
            <PageHeader title={t("title")} note={t("note")} />

            {error ? (
                <ErrorState message={error} onRetry={() => { overview.reload(); plans.reload(); }} />
            ) : loading || !overview.data ? (
                <LoadingState rows={6} />
            ) : cards.length === 0 ? (
                <EmptyState
                    title={t("empty.title")}
                    hint={t("empty.hint")}
                    action={<Link href="/accounts" className="text-sm font-semibold text-accent underline">{t("empty.action")}</Link>}
                />
            ) : (
                <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                    <div className="space-y-8">
                        <ScheduleStrip schedule={overview.data.schedule} currency={mainCurrency} locale={locale} />
                        {cards.map((card) => (
                            <CardSheet key={card.account_id} card={card} plans={byCard.get(card.account_id) ?? []} locale={locale} onAction={act} />
                        ))}
                    </div>
                    <aside>
                        <PurchaseForm
                            cards={cards}
                            categories={categories.data ?? []}
                            locale={locale}
                            onCreated={() => invalidate("ledger")}
                        />
                    </aside>
                </div>
            )}
        </div>
    );
}

/** Önümüzdeki 12 ayın taksit yükü: her ay bir sütun, defter şeridi gibi. */
function ScheduleStrip({ schedule, currency, locale }: { schedule: CardsData["schedule"]; currency: string; locale: string }) {
    const t = useTranslations("cards.schedule");
    const rows = schedule.filter((s) => s.currency === currency);
    const months = useMemo(() => {
        const now = new Date();
        return Array.from({ length: 12 }, (_, i) => {
            const d = new Date(now.getFullYear(), now.getMonth() + i, 1);
            return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}`;
        });
    }, []);
    const amounts = months.map((m) => rows.find((r) => r.month === m)?.amount_minor ?? 0);
    const max = Math.max(...amounts, 1);
    const total = amounts.reduce((a, b) => a + b, 0);
    const short = (month: string) =>
        new Intl.DateTimeFormat(locale === "en" ? "en-US" : "tr-TR", { month: "short" }).format(new Date(`${month}-01T00:00:00`));

    return (
        <Sheet
            title={t("title")}
            id="taksit-takvimi"
            aside={<span className="figures text-sm text-ink-2">{t("total", { amount: formatMoney(unit(total), currency, locale) })}</span>}
        >
            {total === 0 ? (
                <p className="px-4 py-4 text-sm text-ink-2">{t("empty")}</p>
            ) : (
                <>
                    <ol className="grid grid-cols-12 items-end gap-1 px-4 pt-5 pb-2" aria-hidden>
                        {months.map((m, i) => (
                            <li key={m} className="flex flex-col items-center gap-1">
                                <span className="figures hidden text-[0.65rem] text-ink-2 sm:block">{amounts[i] > 0 ? compactMoney(unit(amounts[i]), locale) : ""}</span>
                                <span className="flex h-24 w-full items-end">
                                    <span
                                        className={`w-full rounded-t-[2px] ${i === 0 ? "bg-accent" : "hatch-accent border border-accent/60"}`}
                                        style={{ height: `${amounts[i] === 0 ? 0 : Math.max(4, (amounts[i] / max) * 100)}%` }}
                                    />
                                </span>
                                <span className="text-[0.65rem] text-ink-3 capitalize">{short(m)}</span>
                            </li>
                        ))}
                    </ol>
                    <table className="sr-only">
                        <caption>{t("title")}</caption>
                        <tbody>
                            {months.map((m, i) => (
                                <tr key={m}><th scope="row">{formatMonth(m, locale)}</th><td>{formatMoney(unit(amounts[i]), currency, locale)}</td></tr>
                            ))}
                        </tbody>
                    </table>
                    <p className="border-t border-rule px-4 py-2 text-xs text-ink-3">{t("hint")}</p>
                </>
            )}
        </Sheet>
    );
}

function CardSheet({
    card, plans, locale, onAction,
}: {
    card: CardOverview;
    plans: InstallmentPlan[];
    locale: string;
    onAction: (plan: InstallmentPlan, action: "close" | "cancel" | "delete") => void;
}) {
    const t = useTranslations("cards.card");
    const money = (minor: number) => formatMoney(unit(minor), card.currency, locale);
    const active = plans.filter((p) => p.status === "active");
    const finished = plans.filter((p) => p.status !== "active");

    return (
        <Sheet
            title={card.name}
            id={`kart-${card.account_id}`}
            aside={
                <span className="text-right">
                    <span className="block text-[0.7rem] tracking-wide text-ink-3 uppercase">{t("debt")}</span>
                    <span className={`figures font-serif text-lg font-semibold ${card.debt_minor > 0 ? "text-danger" : "text-ink"}`}>{money(card.debt_minor)}</span>
                </span>
            }
        >
            <div className="space-y-5 px-4 py-4">
                <LimitBar card={card} money={money} />

                {card.last_statement && card.current_period ? (
                    <div className="grid gap-3 sm:grid-cols-2">
                        <StatementSlip
                            heading={t("lastStatement")}
                            dates={t("closedOn", { date: formatDate(card.last_statement.closing_on, locale) })}
                            rows={[
                                [t("statementAmount"), money(card.last_statement.amount_minor)],
                                [t("paid"), money(card.last_statement.paid_minor)],
                            ]}
                            total={[t("remaining"), money(card.last_statement.remaining_minor)]}
                            due={card.last_statement.due_on}
                            daysLeft={card.last_statement.days_left}
                            settled={card.last_statement.remaining_minor === 0}
                            locale={locale}
                        />
                        <StatementSlip
                            heading={t("openPeriod")}
                            dates={t("periodRange", {
                                start: formatDate(card.current_period.start_on, locale),
                                end: formatDate(card.current_period.closing_on, locale),
                            })}
                            rows={[
                                [t("spentSoFar"), money(card.current_period.spent_minor)],
                                [t("upcomingInstallments"), money(card.current_period.upcoming_installments_minor)],
                            ]}
                            total={[t("estimated"), money(card.current_period.spent_minor + card.current_period.upcoming_installments_minor)]}
                            due={card.current_period.due_on}
                            locale={locale}
                        />
                    </div>
                ) : (
                    <p className="rounded-[3px] border border-dashed border-rule-strong px-3 py-2.5 text-sm text-ink-2">
                        {t("noCycle")} <Link href="/accounts" className="font-semibold text-accent underline">{t("setCycle")}</Link>
                    </p>
                )}

                <section aria-labelledby={`taksit-${card.account_id}`}>
                    <h3 id={`taksit-${card.account_id}`} className="mb-1 text-xs font-semibold tracking-wide text-ink-3 uppercase">
                        {t("installments", { count: active.length })}
                    </h3>
                    {active.length === 0 ? (
                        <p className="py-2 text-sm text-ink-2">{t("noInstallments")}</p>
                    ) : (
                        <ul className="divide-y divide-rule">
                            {active.map((p) => <PlanRow key={p.id} plan={p} locale={locale} onAction={onAction} />)}
                        </ul>
                    )}
                    {finished.length > 0 && (
                        <details className="mt-2 text-sm">
                            <summary className="cursor-pointer text-ink-2 hover:text-ink">{t("finished", { count: finished.length })}</summary>
                            <ul className="mt-1 divide-y divide-rule">
                                {finished.map((p) => <PlanRow key={p.id} plan={p} locale={locale} onAction={onAction} />)}
                            </ul>
                        </details>
                    )}
                </section>
            </div>
        </Sheet>
    );
}

/** Limit: kullanılan borç düz, bekleyen taksitler taralı, kalan boş. */
function LimitBar({ card, money }: { card: CardOverview; money: (minor: number) => string }) {
    const t = useTranslations("cards.card");
    if (card.limit_minor === null || card.limit_minor === undefined || card.limit_minor <= 0) {
        return <p className="text-sm text-ink-3">{t("noLimit")}</p>;
    }
    const limit = card.limit_minor;
    const debt = Math.min(card.debt_minor, limit);
    const pending = Math.min(card.pending_installments_minor, limit - debt);
    const available = card.available_minor ?? 0;
    const over = available < 0;
    const pct = (v: number) => `${(v / limit) * 100}%`;

    return (
        <div>
            <div className="flex items-baseline justify-between text-sm">
                <span className="text-ink-2">{t("available")}</span>
                <span className={`figures font-semibold ${over ? "text-danger" : "text-ink"}`}>
                    {money(available)} <span className="font-normal text-ink-3">/ {money(limit)}</span>
                </span>
            </div>
            <div
                className={`mt-1.5 flex h-2.5 overflow-hidden rounded-[2px] border ${over ? "hatch border-danger" : "border-rule-strong bg-paper-2"}`}
                role="img"
                aria-label={t("limitLabel", { debt: money(card.debt_minor), pending: money(card.pending_installments_minor), available: money(available) })}
            >
                <span className="h-full bg-ink" style={{ width: pct(debt) }} />
                <span className="hatch-accent h-full" style={{ width: pct(pending) }} />
            </div>
            <ul className="mt-1.5 flex flex-wrap gap-x-4 gap-y-0.5 text-xs text-ink-2" aria-hidden>
                <li className="inline-flex items-center gap-1.5"><i className="h-2 w-3 rounded-[1px] bg-ink" />{t("legendDebt")} {money(card.debt_minor)}</li>
                <li className="inline-flex items-center gap-1.5"><i className="hatch-accent h-2 w-3 rounded-[1px] border border-accent/60" />{t("legendPending")} {money(card.pending_installments_minor)}</li>
            </ul>
        </div>
    );
}

/** Ekstre fişi: satırlar, çift çizgili toplam ve son ödeme günü. */
function StatementSlip({
    heading, dates, rows, total, due, daysLeft, settled, locale,
}: {
    heading: string;
    dates: string;
    rows: [string, string][];
    total: [string, string];
    due: string;
    daysLeft?: number;
    settled?: boolean;
    locale: string;
}) {
    const t = useTranslations("cards.card");
    const urgent = daysLeft !== undefined && !settled && daysLeft >= 0 && daysLeft <= 3;
    const late = daysLeft !== undefined && !settled && daysLeft < 0;

    return (
        <div className="rounded-[3px] border border-rule bg-paper px-3 py-2.5">
            <p className="flex items-baseline justify-between gap-2">
                <span className="font-serif text-[0.95rem] font-semibold text-ink">{heading}</span>
                <span className="text-xs text-ink-3">{dates}</span>
            </p>
            <dl className="mt-1.5 space-y-0.5 text-sm">
                {rows.map(([label, value]) => (
                    <div key={label} className="flex justify-between gap-3">
                        <dt className="text-ink-2">{label}</dt>
                        <dd className="figures text-ink">{value}</dd>
                    </div>
                ))}
                <div className="double-rule flex justify-between gap-3 pt-1 font-semibold">
                    <dt className="text-ink">{total[0]}</dt>
                    <dd className="figures text-ink">{total[1]}</dd>
                </div>
            </dl>
            <p className="mt-2 flex flex-wrap items-center gap-2 text-xs text-ink-2">
                {t("dueOn", { date: formatDate(due, locale) })}
                {settled && <Tag tone="good">{t("settled")}</Tag>}
                {urgent && <Tag tone="bad">{t("daysLeft", { count: daysLeft })}</Tag>}
                {late && <Tag tone="bad">{t("late")}</Tag>}
            </p>
        </div>
    );
}

function PlanRow({
    plan, locale, onAction,
}: {
    plan: InstallmentPlan;
    locale: string;
    onAction: (plan: InstallmentPlan, action: "close" | "cancel" | "delete") => void;
}) {
    const t = useTranslations("cards.plan");
    const money = (v: string) => formatMoney(v, plan.currency, locale);
    const isActive = plan.status === "active";

    return (
        <li className="py-2.5">
            <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
                <span className="min-w-0 flex-1">
                    <span className="block truncate font-medium text-ink">{plan.description || plan.category}</span>
                    <span className="block text-xs text-ink-3">
                        {plan.category} · {t("bought", { date: formatDate(plan.purchase_date, locale) })} · {money(plan.total)}
                    </span>
                </span>
                <span className="text-right">
                    <span className="figures block text-sm text-ink">{t("perMonth", { amount: money(plan.installment) })}</span>
                    {isActive && plan.next_charge_on && (
                        <span className="block text-xs text-ink-3">{t("next", { date: formatDate(plan.next_charge_on, locale) })}</span>
                    )}
                    {!isActive && <Tag tone={plan.status === "completed" ? "good" : "plain"}>{t(`status.${plan.status}`)}</Tag>}
                </span>
            </div>
            <div className="mt-1.5 flex items-center gap-3">
                <span
                    className="flex flex-1 gap-[2px]"
                    role="img"
                    aria-label={t("progress", { posted: plan.posted_count, count: plan.installment_count })}
                >
                    {Array.from({ length: plan.installment_count }, (_, i) => (
                        <i key={i} className={`h-1.5 flex-1 rounded-[1px] ${i < plan.posted_count ? "bg-ink" : "border border-rule-strong"}`} />
                    ))}
                </span>
                <span className="figures shrink-0 text-xs text-ink-2">{plan.posted_count}/{plan.installment_count}</span>
            </div>
            <div className="mt-1.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                <span className="text-ink-2">{isActive ? t("remaining", { amount: money(plan.remaining) }) : ""}</span>
                <span className="flex gap-1">
                    {isActive && (
                        <>
                            <Button variant="link" className="text-xs" onClick={() => onAction(plan, "close")}>{t("close")}</Button>
                            <Button variant="link" className="text-xs" onClick={() => onAction(plan, "cancel")}>{t("cancel")}</Button>
                        </>
                    )}
                    <Button variant="danger" className="text-xs" onClick={() => onAction(plan, "delete")}>{t("delete")}</Button>
                </span>
            </div>
        </li>
    );
}

function PurchaseForm({
    cards, categories, locale, onCreated,
}: {
    cards: CardOverview[];
    categories: Category[];
    locale: string;
    onCreated: () => Promise<unknown>;
}) {
    const t = useTranslations("cards.form");
    const [form, setForm] = useState(() => ({ ...emptyForm(), account_id: cards[0] ? String(cards[0].account_id) : "" }));
    const [saving, setSaving] = useState(false);
    // Ağ hatasında yeniden denenen gönderim ikinci plan açmasın.
    const key = useRef(newIdempotencyKey());

    const card = cards.find((c) => String(c.account_id) === form.account_id);
    const count = Number(form.installment_count);
    const totalMinor = toMinor(form.amount);
    const preview = totalMinor !== null && totalMinor >= count ? split(totalMinor, count) : null;
    const cur = card?.currency ?? "TRY";

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.post("/installment-plans", {
                account_id: Number(form.account_id),
                category_id: Number(form.category_id),
                // Metin olarak gider: kayan nokta yuvarlaması kuruşu bozmaz.
                amount: normalizeAmountInput(form.amount),
                installment_count: count,
                purchase_date: form.purchase_date,
                description: form.description.trim() || null,
                already_charged: form.already_charged ? Number(form.already_charged) : null,
            }, idempotent(key.current));
            key.current = newIdempotencyKey();
            toast.success(t("created"));
            setForm((f) => ({ ...emptyForm(), account_id: f.account_id }));
            await onCreated();
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        } finally {
            setSaving(false);
        }
    };

    return (
        <form onSubmit={submit} className="space-y-4 lg:sticky lg:top-6" aria-labelledby="taksit-form-baslik">
            <h2 id="taksit-form-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">{t("title")}</h2>
            <label className={labelClass}>{t("card")}
                <select name="account_id" value={form.account_id} onChange={change} required className={fieldClass}>
                    {cards.map((c) => <option key={c.account_id} value={c.account_id}>{c.name} · {c.currency}</option>)}
                </select>
            </label>
            <label className={labelClass}>{t("category")}
                <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                    <option value="">{t("chooseCategory")}</option>
                    {categories.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
            </label>
            <label className={labelClass}>{t("description")} <span className="font-normal text-ink-3">{t("optional")}</span>
                <input name="description" value={form.description} onChange={change} maxLength={200} placeholder={t("descriptionPlaceholder")} className={fieldClass} />
            </label>
            <div className="grid grid-cols-[minmax(0,1fr)_6.5rem] gap-3">
                <label className={labelClass}>{t("amount", { currency: cur })}
                    <input name="amount" type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" value={form.amount} onChange={change} required placeholder="0.00" className={`${fieldClass} figures`} />
                </label>
                <label className={labelClass}>{t("count")}
                    <select name="installment_count" value={form.installment_count} onChange={change} className={`${fieldClass} figures`}>
                        {COUNTS.map((n) => <option key={n} value={n}>{n}</option>)}
                    </select>
                </label>
            </div>
            <label className={labelClass}>{t("date")}
                <input name="purchase_date" type="date" value={form.purchase_date} max={isoDate(new Date())} onChange={change} required className={fieldClass} />
            </label>

            <p className="min-h-[2.5rem] rounded-[3px] bg-paper-2 px-3 py-2 text-sm text-ink-2" aria-live="polite">
                {preview
                    ? preview.first === preview.rest
                        ? t("previewEven", { count, amount: formatMoney(unit(preview.rest), cur, locale) })
                        : t("previewUneven", { first: formatMoney(unit(preview.first), cur, locale), rest: count - 1, amount: formatMoney(unit(preview.rest), cur, locale) })
                    : t("previewEmpty")}
            </p>

            <details className="text-sm">
                <summary className="cursor-pointer text-ink-2 hover:text-ink">{t("olderPurchase")}</summary>
                <label className={`${labelClass} mt-2`}>{t("alreadyCharged")}
                    <input name="already_charged" type="number" min={0} max={count - 1} value={form.already_charged} onChange={change} className={`${fieldClass} figures`} />
                    <span className="mt-1 block text-xs font-normal text-ink-3">{t("alreadyChargedHint")}</span>
                </label>
            </details>

            <Button type="submit" disabled={saving || !form.account_id} className="w-full">
                {saving ? t("saving") : t("submit")}
            </Button>
            {card && !card.statement_day && <p className="text-xs text-ink-3">{t("noCycleHint")}</p>}
        </form>
    );
}
