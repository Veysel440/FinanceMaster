"use client";

import React, { useMemo, useState } from "react";
import { Pencil, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Budget, Category } from "@/api/types";
import { BudgetBar } from "@/components/Charts";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { budgetPeriod, budgetTotals, budgetUsage, periodProgress } from "@/utils/budget";
import { formatDayRange, formatMoney, formatMonth, isoDate } from "@/utils/format";
import { fromMinor, minorOf } from "@/utils/money";

const thisMonth = () => isoDate(new Date()).slice(0, 7);
const emptyForm = () => ({ category_id: "", amount: "", month: thisMonth() });

const Budgets = () => {
    const t = useTranslations("budgets");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";

    const [form, setForm] = useState(emptyForm());
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const budgets = useApi(["ledger", "budgets"], async () => unwrap<Budget[]>(await api.get("/budgets")));
    const invalidate = useInvalidate();

    // Aylara göre grupla, en yeni ay üstte.
    const groups = useMemo(() => {
        const map = new Map<string, Budget[]>();
        for (const b of budgets.data ?? []) {
            const m = b.month.slice(0, 7);
            map.set(m, [...(map.get(m) ?? []), b]);
        }
        return [...map.entries()].sort(([a], [b]) => b.localeCompare(a));
    }, [budgets.data]);

    const money = (minor: number, currency: string) => formatMoney(fromMinor(minor), currency, locale);
    // Yeni bütçe kullanıcının biriminde açılır; düzenlenen bütçe kendi biriminde kalır.
    const formCurrency = budgets.data?.find((b) => b.id === editId)?.currency ?? user?.currency ?? "TRY";

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const reset = () => { setForm(emptyForm()); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload = { category_id: Number(form.category_id), amount: form.amount, month: form.month };
        try {
            if (editId) {
                await api.put(`/budgets/${editId}`, payload);
                toast.success(t("toast.updated"));
            } else {
                await api.post("/budgets", payload);
                toast.success(t("toast.created"));
            }
            reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? t("toast.updateFailed") : t("toast.createFailed")));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm(t("toast.deleteConfirm"))) return;
        try {
            await api.delete(`/budgets/${id}`);
            toast.success(t("toast.deleted"));
            if (editId === id) reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    const startEdit = (b: Budget) => {
        setForm({ category_id: String(b.category_id), amount: String(b.amount), month: b.month.slice(0, 7) });
        setEditId(b.id);
    };

    return (
        <div className="settle">
            <PageHeader
                title={t("header.title")}
                note={t("header.note")}
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label={t("list.ariaLabel")}>
                    {budgets.loading && <LoadingState rows={5} />}
                    {budgets.error && <ErrorState message={budgets.error} onRetry={budgets.reload} />}
                    {budgets.data && !budgets.loading && (
                        groups.length === 0 ? (
                            <EmptyState title={t("list.emptyTitle")} hint={t("list.emptyHint")} />
                        ) : (
                            <div className="space-y-8">
                                {groups.map(([month, items]) => {
                                    const period = budgetPeriod(items[0]);
                                    const progress = periodProgress(period, isoDate(new Date()));
                                    return (
                                        <section key={month} aria-labelledby={`ay-${month}`}>
                                            <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2 border-b border-ink pb-1.5">
                                                <h2 id={`ay-${month}`} className="font-serif text-xl font-semibold">
                                                    {formatMonth(month, locale)}
                                                    <span className="figures ml-2 font-sans text-xs font-normal text-ink-3">{formatDayRange(period.start, period.end, locale)}</span>
                                                </h2>
                                                <span className="figures text-sm text-ink-2">
                                                    {budgetTotals(items).map((sum) => `${money(sum.spent, sum.currency)} / ${money(sum.limit, sum.currency)}`).join(" · ")}
                                                </span>
                                            </div>
                                            <ul>
                                                {items.map((b) => {
                                                    const usage = budgetUsage(b);
                                                    const { limit, spent, remaining, exceeded, near } = usage;
                                                    return (
                                                        <li key={b.id} className={`border-b border-rule py-4 ${editId === b.id ? "bg-accent-wash/60" : ""}`}>
                                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                                <span className="font-medium text-ink">{b.category ?? "-"}</span>
                                                                {exceeded && <Tag tone="bad">{t("list.exceededTag")}</Tag>}
                                                                {near && <Tag tone="accent">{t("list.nearTag")}</Tag>}
                                                                <span className="ml-auto flex gap-0.5">
                                                                    <button
                                                                        onClick={() => startEdit(b)}
                                                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink"
                                                                        title={t("list.edit")}
                                                                    >
                                                                        <Pencil size={15} aria-hidden /><span className="sr-only">{t("list.editSr", { name: b.category ?? "" })}</span>
                                                                    </button>
                                                                    <button
                                                                        onClick={() => handleDelete(b.id)}
                                                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger"
                                                                        title={t("list.delete")}
                                                                    >
                                                                        <Trash2 size={15} aria-hidden /><span className="sr-only">{t("list.deleteSr", { name: b.category ?? "" })}</span>
                                                                    </button>
                                                                </span>
                                                            </div>
                                                            {b.status ? (
                                                                <>
                                                                    <div className="mt-2.5">
                                                                        <BudgetBar usage={usage} progress={progress} label={t("list.usageLabel", { name: b.category ?? t("list.budgetFallback") })} />
                                                                    </div>
                                                                    <div className="figures mt-2 flex flex-wrap justify-between gap-2 text-sm">
                                                                        <span className="text-ink-2">
                                                                            {t.rich("list.spentOfLimit", {
                                                                                spent: money(spent, b.currency),
                                                                                limit: money(limit, b.currency),
                                                                                ink: (c) => <span className="text-ink">{c}</span>,
                                                                            })}
                                                                        </span>
                                                                        <span className={exceeded ? "font-semibold text-danger" : "text-ink-2"}>
                                                                            {t(exceeded ? "list.exceededBy" : "list.remaining", { amount: money(Math.abs(remaining), b.currency) })}
                                                                        </span>
                                                                    </div>
                                                                </>
                                                            ) : (
                                                                <p className="figures mt-2 text-sm text-ink-2">{t("list.limitOnly", { limit: money(limit, b.currency) })}</p>
                                                            )}
                                                            {b.rollover && <RolloverNote budget={b} money={(minor) => money(minor, b.currency)} />}
                                                        </li>
                                                    );
                                                })}
                                            </ul>
                                        </section>
                                    );
                                })}
                            </div>
                        )
                    )}
                </section>

                <form
                    onSubmit={handleSubmit}
                    aria-labelledby="butce-form-baslik"
                    className="h-fit rounded-[4px] border border-rule-strong bg-sheet lg:sticky lg:top-10"
                >
                    <h2 id="butce-form-baslik" className="border-b border-dashed border-rule-strong px-4 py-3 font-serif text-lg font-semibold">
                        {editId ? t("form.titleEdit") : t("form.titleNew")}
                    </h2>
                    <div className="space-y-4 p-4">
                        <label className={labelClass}>{t("form.category")}
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">{t("form.categoryPlaceholder")}</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("form.amount", { currency: formCurrency })}
                            <input name="amount" type="number" inputMode="decimal" min={0.01} step={0.01} value={form.amount} onChange={change} required placeholder={t("form.amountPlaceholder")} className={`${fieldClass} figures`} />
                        </label>
                        <label className={labelClass}>{t("form.month")}
                            <input name="month" type="month" value={form.month} onChange={change} required className={fieldClass} />
                        </label>
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? t("form.saving") : editId ? t("form.update") : t("form.create")}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={reset}>{t("form.cancel")}</Button>}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
};

/** Sınırın devirle nasıl oluştuğu: "1.000 ₺ + 250 ₺ devir". */
function RolloverNote({ budget, money }: { budget: Budget; money: (minor: number) => string }) {
    const t = useTranslations("budgets.rollover");
    if (!budget.rollover) return null;
    const carried = minorOf(budget.rollover.carried);

    return (
        <p className="figures mt-1 text-xs text-ink-3">
            {carried === 0
                ? t("zero")
                : t.rich(carried > 0 ? "plus" : "minus", {
                    amount: money(minorOf(budget.amount)),
                    carried: money(Math.abs(carried)),
                    ink: (c) => <span className="font-medium text-ink">{c}</span>,
                })}
            {budget.rollover.provisional && ` (${t("provisional")})`}
            {minorOf(budget.rollover.available) <= 0 && <span className="text-danger"> {t("spentUp")}</span>}
        </p>
    );
}

export default Budgets;
