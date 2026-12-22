"use client";

import React, { useRef, useState } from "react";
import { ArchiveRestore, History, Pencil, Plus, Repeat, Trash2, Undo2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, Goal, GoalContribution } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Sheet, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, isoDate } from "@/utils/format";
import { normalizeAmountInput } from "@/utils/amountInput";

const emptyForm = { title: "", target_amount: "", current_amount: "", end_date: "" };

const tomorrow = () => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return isoDate(d);
};

const contributionsKey = (goalId: number) => ["goals", goalId, "contributions"];

/** Hedefe katkı (ayır / geri al) fişi. */
function ContributionForm({ goal, onDone }: { goal: Goal; onDone: () => void }) {
    const t = useTranslations("goals.contribution");
    const invalidate = useInvalidate();
    const [kind, setKind] = useState<"deposit" | "withdraw">("deposit");
    const [form, setForm] = useState(() => ({ amount: "", date: isoDate(new Date()), note: "" }));
    const [saving, setSaving] = useState(false);
    const submitKey = useRef(newIdempotencyKey());

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const amount = normalizeAmountInput(form.amount);
        try {
            await api.post(
                `/goals/${goal.id}/contributions`,
                { amount: kind === "withdraw" ? `-${amount}` : amount, date: form.date, note: form.note.trim() || null },
                idempotent(submitKey.current),
            );
            submitKey.current = newIdempotencyKey();
            toast.success(kind === "withdraw" ? t("withdrawn") : t("added"));
            await invalidate("goals");
            onDone();
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        } finally {
            setSaving(false);
        }
    };

    return (
        <form onSubmit={submit} className="mt-4 space-y-3 border-t border-dashed border-rule-strong pt-4" aria-label={t("legend")}>
            <fieldset className="grid w-full grid-cols-2 rounded-[3px] border border-rule-strong p-0.5 sm:w-72">
                <legend className="sr-only">{t("legend")}</legend>
                {(["deposit", "withdraw"] as const).map((v) => (
                    <label
                        key={v}
                        className={`cursor-pointer rounded-[2px] py-1.5 text-center text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                            kind === v ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"
                        }`}
                    >
                        <input type="radio" name="kind" value={v} checked={kind === v} onChange={() => setKind(v)} className="sr-only" />
                        {t(v)}
                    </label>
                ))}
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-[10rem_10rem_minmax(0,1fr)]">
                <label className={labelClass}>{t("amount", { currency: goal.currency })}
                    <input name="amount" value={form.amount} onChange={change} type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" autoComplete="off" required autoFocus placeholder="0.00" className={`${fieldClass} figures`} />
                </label>
                <label className={labelClass}>{t("date")}
                    <input name="date" value={form.date} onChange={change} type="date" max={isoDate(new Date())} required className={fieldClass} />
                </label>
                <label className={labelClass}>{t("note")} <span className="font-normal text-ink-3">{t("optional")}</span>
                    <input name="note" value={form.note} onChange={change} maxLength={255} className={fieldClass} />
                </label>
            </div>
            <p className="text-xs text-ink-3">{t("hint")}</p>
            <div className="flex gap-2">
                <Button type="submit" disabled={saving}>{saving ? t("saving") : t("submit")}</Button>
                <Button type="button" variant="quiet" onClick={onDone}>{t("cancel")}</Button>
            </div>
        </form>
    );
}

/**
 * Hedefin katkı geçmişi; yalnızca açıldığında yüklenir. Otomatik birikimden
 * gelen katkı silinmez: ayı geri alınır, transferi de birlikte gider (ADR 0032).
 */
function ContributionHistory({ goal, locale }: { goal: Goal; locale: string }) {
    const t = useTranslations("goals.contribution");
    const invalidate = useInvalidate();
    const items = useApi(contributionsKey(goal.id), async () => unwrap<GoalContribution[]>(await api.get(`/goals/${goal.id}/contributions`)));

    const remove = async (c: GoalContribution) => {
        if (!window.confirm(t("deleteConfirm"))) return;
        try {
            await api.delete(`/goals/${goal.id}/contributions/${c.id}`);
            toast.success(t("deleted"));
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, t("deleteFailed")));
        }
    };

    const reverse = async (runId: number) => {
        if (!window.confirm(t("reverseConfirm"))) return;
        try {
            await api.post(`/goals/${goal.id}/autosave/runs/${runId}/reverse`, null, idempotent(newIdempotencyKey()));
            toast.success(t("reversed"));
            await Promise.all([invalidate("goals"), invalidate("ledger")]);
        } catch (err) {
            toast.error(errorMessage(err, t("reverseFailed")));
        }
    };

    return (
        <div className="mt-4 border-t border-dashed border-rule-strong pt-3">
            {items.loading && <LoadingState rows={2} />}
            {items.error && <ErrorState message={items.error} onRetry={items.reload} />}
            {items.data && !items.loading && (
                items.data.length === 0 ? (
                    <p className="text-sm text-ink-2">{t("empty")}</p>
                ) : (
                    <ul className="divide-y divide-rule">
                        {items.data.map((c) => {
                            const out = Number(c.amount) < 0;
                            return (
                                <li key={c.id} className="flex items-baseline gap-3 py-2">
                                    <span className="figures w-24 shrink-0 text-xs text-ink-3">{formatDate(c.date, locale)}</span>
                                    <span className="min-w-0 flex-1 text-sm break-words text-ink-2">{c.is_opening ? t("opening") : c.note ?? "—"}</span>
                                    <span className={`figures text-sm font-medium ${out ? "text-danger" : "text-ink"}`}>
                                        {out ? "−" : "+"}{formatMoney(Math.abs(Number(c.amount)), c.currency, locale)}
                                    </span>
                                    {goal.archived ? null : c.autosave_run_id != null ? (
                                        <button onClick={() => reverse(c.autosave_run_id as number)} className="rounded-[3px] p-1 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("reverse")}>
                                            <Undo2 size={14} aria-hidden /><span className="sr-only">{t("reverse")}</span>
                                        </button>
                                    ) : (
                                        <button onClick={() => remove(c)} className="rounded-[3px] p-1 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("delete")}>
                                            <Trash2 size={14} aria-hidden /><span className="sr-only">{t("delete")}</span>
                                        </button>
                                    )}
                                </li>
                            );
                        })}
                    </ul>
                )
            )}
        </div>
    );
}

type Autosave = NonNullable<Goal["autosave"]>;

const DAYS = Array.from({ length: 28 }, (_, i) => i + 1);

/** Otomatik birikim planının gönderilecek gövdesi (ADR 0025). */
const autosavePayload = (a: Pick<Autosave, "mode" | "amount" | "percent" | "day" | "moves_money" | "from_account_id" | "to_account_id">, paused: boolean) => ({
    mode: a.mode,
    day: a.day,
    ...(a.mode === "fixed" ? { amount: a.amount } : { percent: a.percent }),
    // Açıkça gider: hesabı silinmiş transfer planı sessizce yalnız katkıya dönmez (ADR 0045).
    moves_money: a.moves_money,
    from_account_id: a.from_account_id,
    to_account_id: a.to_account_id,
    paused,
});

/** Otomatik birikim planı: her ay sabit tutar ya da önceki ayın gelirinin yüzdesi. */
function AutosaveForm({ goal, onDone }: { goal: Goal; onDone: () => void }) {
    const t = useTranslations("goals.autosave");
    const invalidate = useInvalidate();
    const current = goal.autosave;
    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const [mode, setMode] = useState<Autosave["mode"]>(current?.mode ?? "fixed");
    const [amount, setAmount] = useState(current?.amount ?? "");
    const [percent, setPercent] = useState(current?.percent ?? "");
    const [day, setDay] = useState(current?.day ?? 1);
    const [move, setMove] = useState(current?.moves_money ?? false);
    const [from, setFrom] = useState(current?.from_account_id ? String(current.from_account_id) : "");
    const [to, setTo] = useState(current?.to_account_id ? String(current.to_account_id) : "");
    const [saving, setSaving] = useState(false);

    // Sunucu da denetler: aktif, kart olmayan, hedefle aynı para birimindeki hesaplar.
    const usable = (accounts.data ?? []).filter((a) => !a.archived && a.type !== "credit_card" && a.currency === goal.currency);

    const submit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        try {
            await api.put(`/goals/${goal.id}/autosave`, autosavePayload({
                mode,
                day,
                amount: mode === "fixed" ? normalizeAmountInput(amount) : null,
                percent: mode === "percent" ? normalizeAmountInput(percent) : null,
                moves_money: move,
                from_account_id: move ? Number(from) : null,
                to_account_id: move ? Number(to) : null,
            }, false));
            toast.success(t("saved"));
            await invalidate("goals");
            onDone();
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        } finally {
            setSaving(false);
        }
    };

    const remove = async () => {
        if (!window.confirm(t("removeConfirm"))) return;
        try {
            await api.delete(`/goals/${goal.id}/autosave`);
            toast.success(t("removed"));
            await invalidate("goals");
            onDone();
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        }
    };

    return (
        <form onSubmit={submit} className="mt-4 space-y-3 border-t border-dashed border-rule-strong pt-4" aria-label={t("legend")}>
            <fieldset className="grid w-full grid-cols-2 rounded-[3px] border border-rule-strong p-0.5 sm:w-80">
                <legend className="sr-only">{t("legend")}</legend>
                {(["fixed", "percent"] as const).map((v) => (
                    <label
                        key={v}
                        className={`cursor-pointer rounded-[2px] py-1.5 text-center text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                            mode === v ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"
                        }`}
                    >
                        <input type="radio" name="mode" value={v} checked={mode === v} onChange={() => setMode(v)} className="sr-only" />
                        {t(`mode.${v}`)}
                    </label>
                ))}
            </fieldset>
            <div className="grid gap-3 sm:grid-cols-[10rem_10rem]">
                {mode === "fixed" ? (
                    <label className={labelClass}>{t("amount", { currency: goal.currency })}
                        <input value={amount} onChange={(e) => setAmount(e.target.value)} type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" autoComplete="off" required placeholder="0,00" className={`${fieldClass} figures`} />
                    </label>
                ) : (
                    <label className={labelClass}>{t("percent")}
                        <input value={percent} onChange={(e) => setPercent(e.target.value)} type="text" inputMode="decimal" pattern="\d{1,3}([.,]\d{1,2})?" autoComplete="off" required placeholder="10" className={`${fieldClass} figures`} />
                    </label>
                )}
                <label className={labelClass}>{t("day")}
                    <select value={day} onChange={(e) => setDay(Number(e.target.value))} className={fieldClass}>
                        {DAYS.map((d) => <option key={d} value={d}>{t("dayOption", { day: d })}</option>)}
                    </select>
                </label>
            </div>
            <p className="text-xs text-ink-3">{mode === "fixed" ? t("fixedHint") : t("percentHint")}</p>

            <label className="flex items-center gap-2 text-sm text-ink-2">
                <input type="checkbox" checked={move} onChange={(e) => setMove(e.target.checked)} className="accent-[var(--color-accent)]" />
                {t("move")}
            </label>
            {move && (
                <div className="grid gap-3 sm:grid-cols-2">
                    <label className={labelClass}>{t("from")}
                        <select value={from} onChange={(e) => setFrom(e.target.value)} required className={fieldClass}>
                            <option value="">{t("choose")}</option>
                            {usable.map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                        </select>
                    </label>
                    <label className={labelClass}>{t("to")}
                        <select value={to} onChange={(e) => setTo(e.target.value)} required className={fieldClass}>
                            <option value="">{t("choose")}</option>
                            {usable.filter((a) => String(a.id) !== from).map((a) => <option key={a.id} value={a.id}>{a.name}</option>)}
                        </select>
                    </label>
                    <p className="text-xs text-ink-3 sm:col-span-2">{t("moveHint")}</p>
                </div>
            )}

            <div className="flex flex-wrap gap-2">
                <Button type="submit" disabled={saving}>{saving ? t("saving") : t("submit")}</Button>
                <Button type="button" variant="quiet" onClick={onDone}>{t("cancel")}</Button>
                {current && <Button type="button" variant="quiet" onClick={remove} className="ml-auto text-danger">{t("remove")}</Button>}
            </div>
        </form>
    );
}

/** Kartta planın tek satırlık özeti ve duraklat/sürdür düğmesi. */
function AutosaveSummary({ goal, locale }: { goal: Goal; locale: string }) {
    const t = useTranslations("goals.autosave");
    const invalidate = useInvalidate();
    const a = goal.autosave;
    if (!a) return null;

    const what = a.mode === "fixed"
        ? formatMoney(Number(a.amount), goal.currency, locale)
        : t("percentOfIncome", { value: Number(a.percent).toLocaleString(locale) });

    const toggle = async () => {
        try {
            await api.put(`/goals/${goal.id}/autosave`, autosavePayload(a, !a.paused));
            toast.success(a.paused ? t("resumed") : t("pausedToast"));
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        }
    };

    return (
        <div className="mt-3 flex flex-wrap items-baseline gap-x-3 gap-y-1 rounded-[3px] bg-paper-2 px-3 py-2 text-sm">
            <Repeat size={14} aria-hidden className="self-center text-ink-3" />
            <span className="text-ink-2">
                {t.rich("summary", { what, day: a.day, b: (c) => <span className="font-semibold text-ink">{c}</span> })}
                {a.moves_money && ` · ${t("moves")}`}
            </span>
            {a.needs_accounts ? (
                <Tag tone="bad">{t("status.account")}</Tag>
            ) : a.paused ? (
                <Tag tone={a.last_status === "completed" ? "good" : a.last_status === "account_unavailable" ? "bad" : "plain"}>{a.last_status === "completed" ? t("status.completed") : a.last_status === "account_unavailable" ? t("status.account") : t("status.paused")}</Tag>
            ) : (
                <span className="figures text-xs text-ink-3">{t("next", { date: formatDate(a.next_run_on, locale) })}</span>
            )}
            {!a.needs_accounts && !a.paused && a.last_status === "insufficient" && <span className="text-xs text-danger">{t("status.insufficient")}</span>}
            {!a.needs_accounts && !(a.paused && a.last_status === "completed") && (
                <button type="button" onClick={toggle} className="ml-auto text-xs font-semibold text-accent underline">
                    {a.paused ? t("resume") : t("pause")}
                </button>
            )}
            {a.needs_accounts && <p className="w-full text-xs text-danger">{t("status.needsAccounts")}</p>}
        </div>
    );
}

function GoalCard({ goal: g, locale, editing, onEdit, onDelete }: {
    goal: Goal;
    locale: string;
    editing: boolean;
    onEdit: () => void;
    onDelete: () => void;
}) {
    const t = useTranslations("goals");
    const [panel, setPanel] = useState<"add" | "history" | "autosave" | null>(null);
    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), g.currency, locale);

    const pct = Math.min(Math.max(Number(g.progress) || 0, 0), 100);
    const done = g.status === "completed";
    const bold = (c: React.ReactNode) => <span className="font-semibold text-ink">{c}</span>;

    return (
        <li className={`rounded-[4px] border border-rule bg-sheet p-5 ${editing ? "ring-2 ring-accent" : ""}`}>
            <div className="flex flex-wrap items-start gap-x-3 gap-y-1">
                <h2 className="font-serif text-xl font-semibold text-ink">{g.title}</h2>
                {done && <Tag tone="good">{t("list.completedTag")}</Tag>}
                <span className="ml-auto flex gap-0.5">
                    <button onClick={onEdit} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title={t("list.edit")}>
                        <Pencil size={15} aria-hidden /><span className="sr-only">{t("list.editSr", { name: g.title })}</span>
                    </button>
                    <button onClick={onDelete} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title={t("list.delete")}>
                        <Trash2 size={15} aria-hidden /><span className="sr-only">{t("list.deleteSr", { name: g.title })}</span>
                    </button>
                </span>
            </div>

            <div className="mt-4 flex items-end justify-between gap-4">
                <p className="figures font-serif text-[1.75rem] leading-none font-semibold text-ink">
                    {money(g.current_amount)}
                    <span className="ml-2 font-sans text-sm font-normal text-ink-3">/ {money(g.target_amount)}</span>
                </p>
                <span className="figures text-sm font-semibold text-ink-2">{t("list.percent", { value: Math.round(pct) })}</span>
            </div>

            <div
                className="mt-3 h-3 overflow-hidden rounded-[2px] bg-paper-2"
                role="progressbar"
                aria-valuemin={0}
                aria-valuemax={100}
                aria-valuenow={Math.round(pct)}
                aria-label={t("list.progressLabel", { name: g.title })}
            >
                <div className={`h-full ${done ? "bg-income" : "bg-ink"}`} style={{ width: `${pct}%` }} />
            </div>

            <p className="figures mt-3 text-sm text-ink-2">
                {done ? (
                    t("list.reached", { date: formatDate(g.end_date, locale) })
                ) : (
                    t.rich("list.remaining", {
                        left: money(g.remaining),
                        date: formatDate(g.end_date, locale),
                        monthly: money(g.monthly_needed),
                        ink: (c) => <span className="text-ink">{c}</span>,
                        b: bold,
                    })
                )}
            </p>
            {!done && (
                <p className={`mt-1 text-sm ${g.on_track ? "text-income" : "text-ink-3"}`}>
                    {Number(g.recent_monthly) <= 0
                        ? t("list.pace.none", { needed: money(g.monthly_needed) })
                        : t.rich(g.on_track ? "list.pace.onTrack" : "list.pace.behind", {
                            recent: money(g.recent_monthly),
                            needed: money(g.monthly_needed),
                            b: bold,
                        })}
                </p>
            )}
            <AutosaveSummary goal={g} locale={locale} />

            <div className="mt-4 flex flex-wrap gap-2">
                <Button variant="quiet" onClick={() => setPanel(panel === "add" ? null : "add")} aria-expanded={panel === "add"}>
                    <Plus size={15} aria-hidden /> {t("list.addContribution")}
                </Button>
                <Button variant="quiet" onClick={() => setPanel(panel === "history" ? null : "history")} aria-expanded={panel === "history"}>
                    <History size={15} aria-hidden /> {panel === "history" ? t("list.hideHistory") : t("list.history")}
                </Button>
                {(!done || g.autosave) && (
                    <Button variant="quiet" onClick={() => setPanel(panel === "autosave" ? null : "autosave")} aria-expanded={panel === "autosave"}>
                        <Repeat size={15} aria-hidden /> {g.autosave ? t("list.editAutosave") : t("list.autosave")}
                    </Button>
                )}
            </div>

            {panel === "add" && <ContributionForm goal={g} onDone={() => setPanel("history")} />}
            {panel === "history" && <ContributionHistory goal={g} locale={locale} />}
            {panel === "autosave" && <AutosaveForm goal={g} onDone={() => setPanel(null)} />}
        </li>
    );
}

const Goals = () => {
    const t = useTranslations("goals");
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [form, setForm] = useState(emptyForm);
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const goals = useApi(["goals", "with-archived"], async () => unwrap<Goal[]>(await api.get("/goals", { params: { archived: 1 } })));
    const active = (goals.data ?? []).filter((g) => !g.archived);
    const archivedGoals = (goals.data ?? []).filter((g) => g.archived);
    const [archiveOpen, setArchiveOpen] = useState<number | null>(null);
    const invalidate = useInvalidate();

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const reset = () => { setForm(emptyForm); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const base = {
            title: form.title,
            target_amount: normalizeAmountInput(form.target_amount),
            end_date: form.end_date,
        };
        try {
            if (editId) {
                await api.put(`/goals/${editId}`, base);
                toast.success(t("toast.updated"));
            } else {
                const opening = normalizeAmountInput(form.current_amount);
                await api.post("/goals", opening ? { ...base, current_amount: opening } : base);
                toast.success(t("toast.created"));
            }
            reset();
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, editId ? t("toast.updateFailed") : t("toast.createFailed")));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm(t("toast.deleteConfirm"))) return;
        try {
            const res = await api.delete<{ result: "archived" | "deleted" }>(`/goals/${id}`);
            toast.success(res.data.result === "archived" ? t("toast.archived") : t("toast.deleted"));
            if (editId === id) reset();
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    const restore = async (g: Goal) => {
        try {
            await api.post(`/goals/${g.id}/restore`);
            toast.success(t("toast.restored", { name: g.title }));
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.restoreFailed")));
        }
    };

    const startEdit = (g: Goal) => {
        setForm({ title: g.title, target_amount: String(g.target_amount), current_amount: "", end_date: g.end_date.slice(0, 10) });
        setEditId(g.id);
    };

    return (
        <div className="settle">
            <PageHeader title={t("header.title")} note={t("header.note")} />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label={t("list.ariaLabel")}>
                    {goals.loading && <LoadingState rows={4} />}
                    {goals.error && <ErrorState message={goals.error} onRetry={goals.reload} />}
                    {goals.data && !goals.loading && (
                        active.length === 0 ? (
                            <EmptyState title={t("list.emptyTitle")} hint={t("list.emptyHint")} />
                        ) : (
                            <ul className="space-y-4">
                                {active.map((g) => (
                                    <GoalCard
                                        key={g.id}
                                        goal={g}
                                        locale={locale}
                                        editing={editId === g.id}
                                        onEdit={() => startEdit(g)}
                                        onDelete={() => handleDelete(g.id)}
                                    />
                                ))}
                            </ul>
                        )
                    )}

                    {archivedGoals.length > 0 && (
                        <div className="mt-8">
                            <Sheet title={t("archived.title")} id="hedef-arsivi">
                                <p className="px-4 pt-3 text-xs text-ink-3">{t("archived.note")}</p>
                                <ul className="divide-y divide-rule">
                                    {archivedGoals.map((g) => (
                                        <li key={g.id} className="px-4 py-3 text-ink-2">
                                            <div className="flex flex-wrap items-baseline gap-x-4 gap-y-1">
                                                <span className="min-w-0 flex-1 truncate">{g.title}</span>
                                                <span className="figures text-sm">
                                                    {formatMoney(Number(g.current_amount), g.currency, locale)} / {formatMoney(Number(g.target_amount), g.currency, locale)}
                                                </span>
                                                <button onClick={() => setArchiveOpen(archiveOpen === g.id ? null : g.id)} aria-expanded={archiveOpen === g.id} className="inline-flex items-center gap-1 rounded-[3px] p-1.5 text-xs text-ink-3 hover:bg-paper-2 hover:text-ink">
                                                    <History size={15} aria-hidden />{archiveOpen === g.id ? t("list.hideHistory") : t("list.history")}<span className="sr-only">: {g.title}</span>
                                                </button>
                                                <button onClick={() => restore(g)} className="inline-flex items-center gap-1 rounded-[3px] p-1.5 text-xs text-ink-3 hover:bg-paper-2 hover:text-ink">
                                                    <ArchiveRestore size={15} aria-hidden />{t("archived.restore")}<span className="sr-only">: {g.title}</span>
                                                </button>
                                            </div>
                                            {archiveOpen === g.id && <ContributionHistory goal={g} locale={locale} />}
                                        </li>
                                    ))}
                                </ul>
                            </Sheet>
                        </div>
                    )}
                </section>

                <form onSubmit={handleSubmit} aria-labelledby="hedef-form-baslik" className="h-fit rounded-[4px] border border-rule-strong bg-sheet lg:sticky lg:top-10">
                    <h2 id="hedef-form-baslik" className="border-b border-dashed border-rule-strong px-4 py-3 font-serif text-lg font-semibold">
                        {editId ? t("form.titleEdit") : t("form.titleNew")}
                    </h2>
                    <div className="space-y-4 p-4">
                        <label className={labelClass}>{t("form.title")}
                            <input name="title" value={form.title} onChange={change} maxLength={255} required placeholder={t("form.titlePlaceholder")} className={fieldClass} />
                        </label>
                        <label className={labelClass}>{t("form.target", { currency })}
                            <input name="target_amount" type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" value={form.target_amount} onChange={change} required placeholder={t("form.amountPlaceholder")} className={`${fieldClass} figures`} />
                        </label>
                        {!editId && (
                            <label className={labelClass}>{t("form.current")}
                                <input name="current_amount" type="text" inputMode="decimal" pattern="\d+([.,]\d{1,2})?" value={form.current_amount} onChange={change} placeholder={t("form.amountPlaceholder")} className={`${fieldClass} figures`} />
                                <span className="mt-1 block text-xs font-normal text-ink-3">{t("form.currentHint")}</span>
                            </label>
                        )}
                        <label className={labelClass}>{t("form.endDate")}
                            <input name="end_date" type="date" min={tomorrow()} value={form.end_date} onChange={change} required className={fieldClass} />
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

export default Goals;
