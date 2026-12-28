"use client";

import React, { useRef, useState } from "react";
import { Pause, Pencil, Play, Sparkles, Trash2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, Category, RecurringFrequency, RecurringRule, RecurringSuggestion } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, isoDate } from "@/utils/format";
import { fromMinor, minorOf } from "@/utils/money";
import { isMoneyHidden } from "@/utils/privacy";
import { AMOUNT_PATTERN, normalizeAmountInput } from "@/utils/amountInput";

const FREQUENCIES: RecurringFrequency[] = ["monthly", "weekly", "yearly"];

/** Bir tekrarın aylık karşılığı için çarpan (haftalık 52/12, yıllık 1/12). */
const PER_MONTH: Record<RecurringFrequency, number> = { weekly: 52 / 12, monthly: 1, yearly: 1 / 12 };

const emptyForm = () => ({
    type: "expense" as "income" | "expense",
    account_id: "",
    category_id: "",
    amount: "",
    description: "",
    frequency: "monthly" as RecurringFrequency,
    interval: "1",
    start_date: isoDate(new Date()),
    end_date: "",
});

type Form = ReturnType<typeof emptyForm>;

/**
 * Eski sürümde gizlenen önerilerin anahtarları tarayıcıda saklanıyordu; artık
 * gizleme sunucuda (ADR 0027). Eski liste yalnızca okunur.
 */
const DISMISSED_KEY = "fm.recurring.dismissed";

function readDismissed(): string[] {
    if (typeof window === "undefined") return [];
    try {
        const v = JSON.parse(window.localStorage.getItem(DISMISSED_KEY) ?? "[]");
        return Array.isArray(v) ? v.filter((x) => typeof x === "string") : [];
    } catch {
        return [];
    }
}

const fromSuggestion = (s: RecurringSuggestion): Form => ({
    type: s.type,
    account_id: String(s.account_id),
    category_id: String(s.category_id),
    amount: isMoneyHidden() ? "" : s.amount,
    description: s.description,
    frequency: s.frequency,
    interval: "1",
    start_date: s.next_date,
    end_date: "",
});

const fromRule = (r: RecurringRule): Form => ({
    type: r.type,
    account_id: String(r.account_id),
    category_id: String(r.category_id),
    amount: r.amount,
    description: r.description ?? "",
    frequency: r.frequency,
    interval: String(r.interval),
    start_date: r.start_date,
    end_date: r.end_date ?? "",
});

export default function RecurringPage() {
    const t = useTranslations("recurring");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const invalidate = useInvalidate();

    const rules = useApi(["ledger", "recurring"], async () => unwrap<RecurringRule[]>(await api.get("/recurring-rules")));
    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));

    const suggestions = useApi(["ledger", "recurring", "suggestions"], async () => unwrap<RecurringSuggestion[]>(await api.get("/recurring-rules/suggestions")));
    const [dismissed, setDismissed] = useState<string[]>(readDismissed);
    const [busyKey, setBusyKey] = useState<string | null>(null);
    const amountRef = useRef<HTMLInputElement>(null);

    const [editing, setEditing] = useState<RecurringRule | null>(null);
    const [form, setForm] = useState<Form>(emptyForm);
    const [saving, setSaving] = useState(false);
    const submitKey = useRef(newIdempotencyKey());

    const accountList = (accounts.data ?? []).filter((a) => !a.archived || String(a.id) === form.account_id);
    const accountId = form.account_id || String(accountList[0]?.id ?? "");
    const formCurrency = accountList.find((a) => String(a.id) === accountId)?.currency ?? user?.currency ?? "TRY";

    const list = rules.data ?? [];
    const name = (r: RecurringRule) => r.description || r.category || "";

    // Çalışan gider kurallarının aylık karşılığı, para birimine göre.
    const monthlyLoad = list
        .filter((r) => r.type === "expense" && !r.paused && r.next_run_on)
        .reduce<Record<string, number>>((acc, r) => {
            acc[r.currency] = (acc[r.currency] ?? 0) + Math.round((minorOf(r.amount) * PER_MONTH[r.frequency]) / r.interval);
            return acc;
        }, {});

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const reset = () => {
        setEditing(null);
        setForm(emptyForm());
    };

    const startEdit = (r: RecurringRule) => {
        setEditing(r);
        setForm(fromRule(r));
    };

    const visibleSuggestions = (suggestions.data ?? []).filter((s) => !dismissed.includes(s.key));

    const dismiss = async (s: RecurringSuggestion) => {
        setBusyKey(s.key);
        try {
            await api.post(`/recurring-rules/suggestions/${s.key}/dismiss`);
            setDismissed((d) => [...d, s.key]);
            toast(t("suggestions.dismissed"));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("suggestions.dismissFailed")));
        } finally {
            setBusyKey(null);
        }
    };

    /** Tek tıkla kural: tutar, hesap ve ilk tarih sunucuda kayıtlardan hesaplanır. */
    const accept = async (s: RecurringSuggestion) => {
        setBusyKey(s.key);
        try {
            const created = unwrap<RecurringRule>(
                await api.post(`/recurring-rules/suggestions/${s.key}/accept`, {}, idempotent(newIdempotencyKey())),
            );
            toast.success(t("suggestions.accepted", { name: created.description ?? s.description, date: formatDate(created.start_date, locale) }));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("suggestions.acceptFailed")));
        } finally {
            setBusyKey(null);
        }
    };

    const applySuggestion = (s: RecurringSuggestion) => {
        setEditing(null);
        setForm(fromSuggestion(s));
        toast(t("suggestions.filled"));
        amountRef.current?.scrollIntoView({ behavior: "smooth", block: "center" });
        amountRef.current?.focus({ preventScroll: true });
    };

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const common = {
            type: form.type,
            account_id: Number(accountId),
            category_id: Number(form.category_id),
            amount: normalizeAmountInput(form.amount),
            description: form.description.trim() || null,
            end_date: form.end_date || null,
        };
        try {
            if (editing) {
                await api.put(`/recurring-rules/${editing.id}`, common);
                toast.success(t("toast.updated"));
            } else {
                const created = unwrap<RecurringRule>(
                    await api.post(
                        "/recurring-rules",
                        { ...common, frequency: form.frequency, interval: Number(form.interval) || 1, start_date: form.start_date },
                        idempotent(submitKey.current),
                    ),
                );
                submitKey.current = newIdempotencyKey();
                toast.success(created.occurrence_count > 0 ? t("toast.createdWithBackfill", { count: created.occurrence_count }) : t("toast.created"));
            }
            reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.saveFailed")));
        } finally {
            setSaving(false);
        }
    };

    const togglePause = async (r: RecurringRule) => {
        try {
            await api.put(`/recurring-rules/${r.id}`, { paused: !r.paused });
            toast.success(r.paused ? t("toast.resumed") : t("toast.paused"));
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.saveFailed")));
        }
    };

    const remove = async (r: RecurringRule) => {
        if (!window.confirm(t("toast.confirmDelete", { name: name(r) }))) return;
        try {
            await api.delete(`/recurring-rules/${r.id}`);
            toast.success(t("toast.deleted"));
            if (editing?.id === r.id) reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    return (
        <div className="settle">
            <PageHeader title={t("title")} note={t("note")} />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="min-w-0 space-y-6">
                {visibleSuggestions.length > 0 && (
                    <Sheet title={t("suggestions.title")} id="oneriler" className="border-accent/40">
                        <p className="flex gap-2 border-b border-rule px-4 py-2.5 text-sm text-ink-2">
                            <Sparkles size={16} aria-hidden className="mt-0.5 shrink-0 text-accent" />
                            {t("suggestions.hint")}
                        </p>
                        <ul className="divide-y divide-rule">
                            {visibleSuggestions.map((s) => (
                                <li key={s.key} className="flex flex-wrap items-center gap-x-3 gap-y-2 px-4 py-3">
                                    <div className="min-w-0 flex-1 basis-56">
                                        <p className="break-words font-medium text-ink">{s.description}</p>
                                        {/* Satır yalnızca parçaların arasından kırılır: ayraç sonraki parçaya
                                            bağlı, "6 kez, son 8 Ara 2026" bölünmez; yıl tek başına alt satıra düşmez. */}
                                        <p className="mt-0.5 break-words text-xs text-ink-3">
                                            <span className="whitespace-nowrap font-medium text-ink-2">{t(`suggestions.every.${s.frequency}`)}</span>
                                            {" "}·{" "}{s.category}
                                            {" "}·{" "}{s.account}
                                            {" "}<span className="whitespace-nowrap">·{" "}{t("suggestions.meta", { count: s.occurrences, date: formatDate(s.last_date, locale) })}</span>
                                        </p>
                                    </div>
                                    <span className={`figures shrink-0 font-serif text-lg font-semibold ${s.type === "income" ? "text-income" : "text-ink"}`}>
                                        {s.amount_varies && <span className="mr-1 font-sans text-xs font-normal text-ink-3">{t("suggestions.approx")}</span>}
                                        {s.type === "income" ? "+" : "−"}{formatMoney(s.amount, s.currency, locale)}
                                    </span>
                                    <span className="flex shrink-0 items-center gap-1">
                                        <Button onClick={() => accept(s)} disabled={busyKey !== null} aria-label={t("suggestions.acceptItem", { name: s.description })} className="py-1.5">
                                            {t("suggestions.accept")}
                                        </Button>
                                        <Button variant="quiet" onClick={() => applySuggestion(s)} disabled={busyKey !== null} aria-label={t("suggestions.createItem", { name: s.description })} className="py-1.5">
                                            {t("suggestions.create")}
                                        </Button>
                                        <button onClick={() => dismiss(s)} disabled={busyKey !== null} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink disabled:opacity-50" title={t("suggestions.dismiss")}>
                                            <X size={15} aria-hidden /><span className="sr-only">{t("suggestions.dismissItem", { name: s.description })}</span>
                                        </button>
                                    </span>
                                </li>
                            ))}
                        </ul>
                    </Sheet>
                )}
                <Sheet
                    title={t("list.title")}
                    id="kurallar"
                    aside={
                        Object.keys(monthlyLoad).length > 0 && (
                            <span className="figures text-sm text-ink-2">
                                {t("list.monthlyLoad", {
                                    amount: Object.entries(monthlyLoad).map(([cur, v]) => formatMoney(fromMinor(v), cur, locale)).join(" · "),
                                })}
                            </span>
                        )
                    }
                >
                    {rules.loading && <div className="p-4"><LoadingState rows={4} /></div>}
                    {rules.error && <div className="p-4"><ErrorState message={rules.error} onRetry={rules.reload} /></div>}
                    {rules.data && !rules.loading && (
                        list.length === 0 ? (
                            <div className="p-4"><EmptyState title={t("list.emptyTitle")} hint={t("list.emptyHint")} /></div>
                        ) : (
                            <ul className="divide-y divide-rule">
                                {list.map((r) => {
                                    const finished = !r.next_run_on;
                                    const dim = r.paused || finished;
                                    return (
                                        <li key={r.id} className={`px-4 py-3.5 ${editing?.id === r.id ? "bg-paper-2" : ""}`}>
                                            <div className="flex items-baseline gap-3">
                                                <span className={`min-w-0 flex-1 truncate font-medium text-ink ${dim ? "opacity-70" : ""}`}>{name(r)}</span>
                                                <span className={`figures shrink-0 text-right font-serif text-lg font-semibold ${r.type === "income" ? "text-income" : "text-ink"} ${dim ? "opacity-70" : ""}`}>
                                                    {r.type === "income" ? "+" : "−"}{formatMoney(r.amount, r.currency, locale)}
                                                </span>
                                                <span className="flex shrink-0 gap-0.5 self-center">
                                                    {!finished && (
                                                        <button onClick={() => togglePause(r)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={r.paused ? t("list.resume") : t("list.pause")}>
                                                            {r.paused ? <Play size={15} aria-hidden /> : <Pause size={15} aria-hidden />}
                                                            <span className="sr-only">{r.paused ? t("list.resume") : t("list.pause")}: {name(r)}</span>
                                                        </button>
                                                    )}
                                                    <button onClick={() => startEdit(r)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={t("list.edit")}>
                                                        <Pencil size={15} aria-hidden /><span className="sr-only">{t("list.editItem", { name: name(r) })}</span>
                                                    </button>
                                                    <button onClick={() => remove(r)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("list.delete")}>
                                                        <Trash2 size={15} aria-hidden /><span className="sr-only">{t("list.deleteItem", { name: name(r) })}</span>
                                                    </button>
                                                </span>
                                            </div>
                                            <p className={`mt-0.5 flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-ink-3 ${dim ? "opacity-80" : ""}`}>
                                                {r.paused ? (
                                                    <Tag>{t("list.paused")}</Tag>
                                                ) : finished ? (
                                                    <Tag>{t("list.finished")}</Tag>
                                                ) : (
                                                    <span className="font-medium text-ink-2">{t("list.next", { date: formatDate(r.next_run_on!, locale) })}</span>
                                                )}
                                                <span>{t(`frequency.${r.frequency}`, { interval: r.interval })}</span>
                                                <span>{r.category} · {r.account}</span>
                                                <span>{t("list.count", { count: r.occurrence_count })}</span>
                                            </p>
                                        </li>
                                    );
                                })}
                            </ul>
                        )
                    )}
                </Sheet>
                </div>

                <aside>
                    <form onSubmit={submit} className="space-y-4" aria-labelledby="kural-baslik">
                        <h2 id="kural-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">
                            {editing ? t("form.editTitle") : t("form.createTitle")}
                        </h2>
                        <fieldset className="grid grid-cols-2 rounded-[3px] border border-rule-strong p-0.5">
                            <legend className="sr-only">{t("form.typeLegend")}</legend>
                            {(["expense", "income"] as const).map((v) => (
                                <label
                                    key={v}
                                    className={`cursor-pointer rounded-[2px] py-1.5 text-center text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                                        form.type === v ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"
                                    }`}
                                >
                                    <input type="radio" name="type" value={v} checked={form.type === v} onChange={change} className="sr-only" />
                                    {t(`form.${v}`)}
                                </label>
                            ))}
                        </fieldset>
                        {accountList.length > 1 && (
                            <label className={labelClass}>{t("form.account")}
                                <select name="account_id" value={accountId} onChange={change} required className={fieldClass}>
                                    {accountList.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                </select>
                            </label>
                        )}
                        <label className={labelClass}>{t("form.amount", { currency: formCurrency })}
                            <input ref={amountRef} name="amount" value={form.amount} onChange={change} type="text" inputMode="decimal" pattern={AMOUNT_PATTERN} autoComplete="off" required placeholder="0.00" className={`${fieldClass} figures font-serif text-xl font-semibold`} />
                        </label>
                        <label className={labelClass}>{t("form.category")}
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">{t("form.categoryPlaceholder")}</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("form.description")} <span className="font-normal text-ink-3">{t("form.optional")}</span>
                            <input name="description" value={form.description} onChange={change} maxLength={255} placeholder={t("form.descriptionPlaceholder")} className={fieldClass} />
                        </label>
                        <div className="grid grid-cols-[5.5rem_minmax(0,1fr)] gap-2">
                            <label className={labelClass}>{t("form.every")}
                                <input name="interval" value={form.interval} onChange={change} type="number" min={1} max={52} required disabled={editing !== null} className={`${fieldClass} figures`} />
                            </label>
                            <label className={labelClass}>{t("form.frequency")}
                                <select name="frequency" value={form.frequency} onChange={change} disabled={editing !== null} className={fieldClass}>
                                    {FREQUENCIES.map((f) => <option key={f} value={f}>{t(`unit.${f}`)}</option>)}
                                </select>
                            </label>
                        </div>
                        <label className={labelClass}>{t("form.start")}
                            <input name="start_date" value={form.start_date} onChange={change} type="date" required disabled={editing !== null} className={fieldClass} />
                            {!editing && <span className="mt-1 block text-xs font-normal text-ink-3">{t("form.startHint")}</span>}
                        </label>
                        <label className={labelClass}>{t("form.end")} <span className="font-normal text-ink-3">{t("form.optional")}</span>
                            <input name="end_date" value={form.end_date} onChange={change} type="date" min={form.start_date} className={fieldClass} />
                            <span className="mt-1 block text-xs font-normal text-ink-3">{t("form.endHint")}</span>
                        </label>
                        {editing && <p className="text-xs text-ink-3">{t("form.scheduleLocked")}</p>}
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? t("form.saving") : editing ? t("form.save") : t("form.submit")}
                            </Button>
                            {editing && <Button type="button" variant="quiet" onClick={reset}>{t("form.cancel")}</Button>}
                        </div>
                    </form>
                </aside>
            </div>
        </div>
    );
}
