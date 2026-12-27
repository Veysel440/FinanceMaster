"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { ArrowRight, Pause, Pencil, Play, Trash2, Wand2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Account, Category, CategorySuggestion, RuleApplyResult, RuleMatchType, TransactionRule } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { formatDate, formatMoney } from "@/utils/format";
import { AMOUNT_PATTERN, normalizeAmountInput } from "@/utils/amountInput";

const MATCH_TYPES: RuleMatchType[] = ["contains", "starts_with", "equals"];

const emptyForm = () => ({
    name: "",
    match_type: "contains" as RuleMatchType,
    pattern: "",
    type: "" as "" | "income" | "expense",
    account_id: "",
    amount_min: "",
    amount_max: "",
    category_id: "",
    rename_to: "",
    priority: "100",
    is_active: true,
});

type Form = ReturnType<typeof emptyForm>;

const fromRule = (r: TransactionRule): Form => ({
    name: r.name,
    match_type: r.match_type,
    pattern: r.pattern,
    type: r.type ?? "",
    account_id: r.account_id === null ? "" : String(r.account_id),
    amount_min: r.amount_min ?? "",
    amount_max: r.amount_max ?? "",
    category_id: String(r.category_id),
    rename_to: r.rename_to ?? "",
    priority: String(r.priority),
    is_active: r.is_active,
});

const decimal = (v: string) => (v.trim() === "" ? null : normalizeAmountInput(v));

/**
 * Kategori kuralları: banka metnine göre kategori (ve temiz ad) veren
 * kurallar. İçe aktarmada ve kayıt fişinde geçmişten önce gelir.
 */
export default function RulesPage() {
    const t = useTranslations("rules");
    const { user } = useAuth();
    const locale = user?.locale ?? "tr";
    const invalidate = useInvalidate();

    const rules = useApi(["categories", "rules"], async () => unwrap<TransactionRule[]>(await api.get("/transaction-rules")));
    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));

    const [editing, setEditing] = useState<TransactionRule | null>(null);
    const [form, setForm] = useState<Form>(emptyForm);
    const [saving, setSaving] = useState(false);
    const [busyId, setBusyId] = useState<number | null>(null);

    const list = rules.data ?? [];
    const activeAccounts = (accounts.data ?? []).filter((a) => !a.archived || String(a.id) === form.account_id);
    const amountCurrency =
        (form.account_id && activeAccounts.find((a) => String(a.id) === form.account_id)?.currency) || user?.currency || "TRY";

    // Canlı deneme: yazılan banka metnini hangi kural yakalıyor?
    const [probe, setProbe] = useState("");
    const probeText = useDebouncedValue(probe.trim(), 300);
    const [probeResult, setProbeResult] = useState<{ text: string; hit: CategorySuggestion } | null>(null);
    useEffect(() => {
        if (probeText.length < 2) return;
        let active = true;
        api.get("/categories/suggest", { params: { description: probeText } })
            .then((res) => active && setProbeResult({ text: probeText, hit: unwrap<CategorySuggestion>(res) }))
            .catch(() => undefined);
        return () => {
            active = false;
        };
    }, [probeText]);
    const hit = probeResult && probeResult.text === probeText && probeText.length >= 2 ? probeResult.hit : null;
    const hitRuleId = hit?.match === "rule" ? hit.rule_id : null;
    const categoryName = (id: number | null) => (categories.data ?? []).find((c) => c.id === id)?.name ?? "";

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
        const { name, value, type } = e.target;
        setForm((f) => ({ ...f, [name]: type === "checkbox" ? (e.target as HTMLInputElement).checked : value }));
    };

    const reset = () => {
        setEditing(null);
        setForm(emptyForm());
    };

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const body = {
            name: form.name.trim(),
            match_type: form.match_type,
            pattern: form.pattern.trim(),
            type: form.type || null,
            account_id: form.account_id ? Number(form.account_id) : null,
            amount_min: decimal(form.amount_min),
            amount_max: decimal(form.amount_max),
            currency: amountCurrency,
            category_id: Number(form.category_id),
            rename_to: form.rename_to.trim() || null,
            priority: Number(form.priority) || 100,
            is_active: form.is_active,
        };
        try {
            if (editing) {
                await api.put(`/transaction-rules/${editing.id}`, body);
                toast.success(t("toast.updated"));
            } else {
                await api.post("/transaction-rules", body);
                toast.success(t("toast.created"));
            }
            reset();
            await invalidate("categories");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.saveFailed")));
        } finally {
            setSaving(false);
        }
    };

    const toggle = async (r: TransactionRule) => {
        try {
            await api.put(`/transaction-rules/${r.id}`, { is_active: !r.is_active });
            await invalidate("categories");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.saveFailed")));
        }
    };

    const remove = async (r: TransactionRule) => {
        if (!window.confirm(t("toast.confirmDelete", { name: r.name }))) return;
        try {
            await api.delete(`/transaction-rules/${r.id}`);
            toast.success(t("toast.deleted"));
            if (editing?.id === r.id) reset();
            await invalidate("categories");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.saveFailed")));
        }
    };

    /** Önce kaç kaydın değişeceği gösterilir; onaydan sonra yazılır. */
    const apply = async (r: TransactionRule) => {
        setBusyId(r.id);
        try {
            const dry = unwrap<RuleApplyResult>(await api.post(`/transaction-rules/${r.id}/apply`, { dry_run: true }));
            if (dry.changed === 0) {
                toast(t("apply.nothing", { matched: dry.matched }));
                return;
            }
            const examples = dry.sample.slice(0, 3).map((s) => `• ${s.description ?? ""}`).join("\n");
            if (!window.confirm(t("apply.confirm", { name: r.name, count: dry.changed, category: r.category ?? "" }) + (examples ? `\n\n${examples}` : ""))) return;

            const done = unwrap<RuleApplyResult>(await api.post(`/transaction-rules/${r.id}/apply`));
            toast.success(done.truncated ? t("apply.partial", { count: done.applied }) : t("apply.done", { count: done.applied }));
            await invalidate("ledger", "categories");
        } catch (err) {
            toast.error(errorMessage(err, t("apply.failed")));
        } finally {
            setBusyId(null);
        }
    };

    const amountText = (r: TransactionRule) => {
        const cur = r.currency ?? "TRY";
        if (r.amount_min && r.amount_max) return t("sentence.between", { min: formatMoney(r.amount_min, cur, locale), max: formatMoney(r.amount_max, cur, locale) });
        if (r.amount_min) return t("sentence.atLeast", { min: formatMoney(r.amount_min, cur, locale) });
        if (r.amount_max) return t("sentence.atMost", { max: formatMoney(r.amount_max, cur, locale) });
        return null;
    };

    return (
        <div className="settle">
            <PageHeader title={t("title")} note={t("note")} />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <div className="min-w-0 space-y-6">
                    <section aria-labelledby="deneme" className="rounded-[3px] border border-rule-strong bg-sheet p-4">
                        <h2 id="deneme" className="font-serif text-base font-semibold text-ink">{t("probe.title")}</h2>
                        <input
                            value={probe}
                            onChange={(e) => setProbe(e.target.value)}
                            placeholder={t("probe.placeholder")}
                            maxLength={255}
                            className={`${fieldClass} figures uppercase placeholder:normal-case`}
                            aria-describedby="deneme-sonuc"
                        />
                        <p id="deneme-sonuc" className="mt-2 min-h-5 text-sm text-ink-2" aria-live="polite">
                            {hit === null ? (
                                probeText.length >= 2 ? "" : t("probe.hint")
                            ) : hit.match === "rule" ? (
                                <span className="inline-flex flex-wrap items-center gap-1.5">
                                    <Tag tone="accent">{t("probe.byRule")}</Tag>
                                    <span className="font-medium text-ink">{list.find((r) => r.id === hit.rule_id)?.name}</span>
                                    <ArrowRight size={14} aria-hidden className="text-ink-3" />
                                    <span className="font-medium text-ink">{categoryName(hit.category_id)}</span>
                                    {hit.rename_to && <span className="text-ink-3">· {t("probe.renamed", { name: hit.rename_to })}</span>}
                                </span>
                            ) : hit.category_id !== null ? (
                                t("probe.byHistory", { category: categoryName(hit.category_id) })
                            ) : (
                                t("probe.none")
                            )}
                        </p>
                    </section>

                    <Sheet title={t("list.title")} aside={<span className="text-sm text-ink-3">{t("list.order")}</span>}>
                        {rules.loading && <div className="p-4"><LoadingState rows={4} /></div>}
                        {rules.error && <div className="p-4"><ErrorState message={rules.error} onRetry={rules.reload} /></div>}
                        {rules.data && !rules.loading && (
                            list.length === 0 ? (
                                <div className="p-4"><EmptyState title={t("list.emptyTitle")} hint={t("list.emptyHint")} /></div>
                            ) : (
                                <ol className="divide-y divide-rule">
                                    {list.map((r, i) => {
                                        const amount = amountText(r);
                                        const caught = hitRuleId === r.id;
                                        return (
                                            <li
                                                key={r.id}
                                                className={`flex gap-3 px-4 py-3.5 transition-colors ${editing?.id === r.id || caught ? "bg-paper-2" : ""} ${caught ? "shadow-[inset_3px_0_0_var(--color-accent)]" : ""}`}
                                            >
                                                <span className="figures w-6 shrink-0 pt-0.5 text-right font-serif text-sm text-ink-3">{i + 1}</span>
                                                <div className={`min-w-0 flex-1 ${r.is_active ? "" : "opacity-60"}`}>
                                                    <p className="flex flex-wrap items-baseline gap-x-2">
                                                        <span className="font-medium text-ink">{r.name}</span>
                                                        {!r.is_active && <Tag>{t("list.inactive")}</Tag>}
                                                    </p>
                                                    <p className="mt-1 text-sm leading-relaxed text-ink-2">
                                                        {t(`sentence.${r.match_type}`)}{" "}
                                                        <code className="rounded-[2px] bg-paper-2 px-1.5 py-0.5 font-mono text-[0.8rem] text-ink">{r.pattern}</code>
                                                        {r.type && <> · {t(`sentence.${r.type}`)}</>}
                                                        {r.account && <> · {t("sentence.account", { name: r.account })}</>}
                                                        {amount && <> · {amount}</>}
                                                        <ArrowRight size={14} aria-hidden className="mx-1.5 inline text-accent" />
                                                        <span className="font-medium text-ink">{r.category}</span>
                                                        {r.rename_to && <> {t("sentence.rename", { name: r.rename_to })}</>}
                                                    </p>
                                                    {r.last_applied_at && (
                                                        <p className="mt-0.5 text-xs text-ink-3">{t("list.lastApplied", { date: formatDate(r.last_applied_at.slice(0, 10), locale) })}</p>
                                                    )}
                                                </div>
                                                <span className="flex shrink-0 gap-0.5 self-start">
                                                    <button onClick={() => apply(r)} disabled={busyId !== null} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-accent disabled:opacity-50" title={t("list.apply")}>
                                                        <Wand2 size={15} aria-hidden /><span className="sr-only">{t("list.applyItem", { name: r.name })}</span>
                                                    </button>
                                                    <button onClick={() => toggle(r)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={r.is_active ? t("list.pause") : t("list.resume")}>
                                                        {r.is_active ? <Pause size={15} aria-hidden /> : <Play size={15} aria-hidden />}
                                                        <span className="sr-only">{r.is_active ? t("list.pause") : t("list.resume")}: {r.name}</span>
                                                    </button>
                                                    <button onClick={() => { setEditing(r); setForm(fromRule(r)); }} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={t("list.edit")}>
                                                        <Pencil size={15} aria-hidden /><span className="sr-only">{t("list.editItem", { name: r.name })}</span>
                                                    </button>
                                                    <button onClick={() => remove(r)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("list.delete")}>
                                                        <Trash2 size={15} aria-hidden /><span className="sr-only">{t("list.deleteItem", { name: r.name })}</span>
                                                    </button>
                                                </span>
                                            </li>
                                        );
                                    })}
                                </ol>
                            )
                        )}
                    </Sheet>
                    <p className="text-sm text-ink-3">
                        {t("importHint")} <Link href="/import" className="text-accent underline-offset-2 hover:underline">{t("importLink")}</Link>
                    </p>
                </div>

                <aside>
                    <form onSubmit={submit} className="space-y-4" aria-labelledby="kural-baslik">
                        <h2 id="kural-baslik" className="border-b border-rule pb-2 font-serif text-lg font-semibold text-ink">
                            {editing ? t("form.editTitle") : t("form.createTitle")}
                        </h2>
                        <label className={labelClass}>{t("form.name")}
                            <input name="name" value={form.name} onChange={change} required maxLength={100} placeholder={t("form.namePlaceholder")} className={fieldClass} />
                        </label>
                        <fieldset className="space-y-2">
                            <legend className={labelClass}>{t("form.when")}</legend>
                            <select name="match_type" value={form.match_type} onChange={change} aria-label={t("form.matchType")} className={fieldClass}>
                                {MATCH_TYPES.map((m) => <option key={m} value={m}>{t(`sentence.${m}`)}</option>)}
                            </select>
                            <input name="pattern" value={form.pattern} onChange={change} required maxLength={100} aria-label={t("form.pattern")} placeholder={t("form.patternPlaceholder")} className={fieldClass} />
                            <span className="block text-xs text-ink-3">{t("form.patternHint")}</span>
                        </fieldset>
                        <label className={labelClass}>{t("form.category")}
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">{t("form.categoryPlaceholder")}</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("form.renameTo")} <span className="font-normal text-ink-3">{t("form.optional")}</span>
                            <input name="rename_to" value={form.rename_to} onChange={change} maxLength={200} placeholder={t("form.renamePlaceholder")} className={fieldClass} />
                        </label>
                        <details className="rounded-[3px] border border-rule px-3 py-2" open={Boolean(form.type || form.account_id || form.amount_min || form.amount_max)}>
                            <summary className="cursor-pointer text-sm font-medium text-ink-2">{t("form.narrow")}</summary>
                            <div className="mt-3 space-y-3">
                                <label className={labelClass}>{t("form.type")}
                                    <select name="type" value={form.type} onChange={change} className={fieldClass}>
                                        <option value="">{t("form.anyType")}</option>
                                        <option value="expense">{t("sentence.expense")}</option>
                                        <option value="income">{t("sentence.income")}</option>
                                    </select>
                                </label>
                                <label className={labelClass}>{t("form.account")}
                                    <select name="account_id" value={form.account_id} onChange={change} className={fieldClass}>
                                        <option value="">{t("form.anyAccount")}</option>
                                        {activeAccounts.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                    </select>
                                </label>
                                <div className="grid grid-cols-2 gap-2">
                                    <label className={labelClass}>{t("form.amountMin", { currency: amountCurrency })}
                                        <input name="amount_min" value={form.amount_min} onChange={change} inputMode="decimal" pattern={AMOUNT_PATTERN} placeholder="0.00" className={`${fieldClass} figures`} />
                                    </label>
                                    <label className={labelClass}>{t("form.amountMax", { currency: amountCurrency })}
                                        <input name="amount_max" value={form.amount_max} onChange={change} inputMode="decimal" pattern={AMOUNT_PATTERN} placeholder="0.00" className={`${fieldClass} figures`} />
                                    </label>
                                </div>
                            </div>
                        </details>
                        <div className="grid grid-cols-[6rem_minmax(0,1fr)] items-end gap-3">
                            <label className={labelClass}>{t("form.priority")}
                                <input name="priority" value={form.priority} onChange={change} type="number" min={1} max={1000} className={`${fieldClass} figures`} />
                            </label>
                            <label className="flex items-center gap-2 pb-2 text-sm text-ink-2">
                                <input name="is_active" type="checkbox" checked={form.is_active} onChange={change} className="accent-accent" />
                                {t("form.active")}
                            </label>
                        </div>
                        <p className="text-xs text-ink-3">{t("form.priorityHint")}</p>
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
