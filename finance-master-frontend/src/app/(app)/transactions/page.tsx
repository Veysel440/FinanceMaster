"use client";

import React, { useEffect, useRef, useState } from "react";
import { useSearchParams } from "next/navigation";
import Link from "next/link";
import { ChevronLeft, ChevronRight, Pencil, Trash2, X } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, Category, Transaction } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Amount, Button, PageHeader, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, isoDate } from "@/utils/format";

type Meta = { current_page: number; last_page: number; total: number };

const emptyForm = (account_id = "") => ({ account_id, category_id: "", type: "expense", amount: "", date: isoDate(new Date()), description: "" });

const Transactions = () => {
    const t = useTranslations("transactions");
    const { user } = useAuth();
    const searchParams = useSearchParams();
    const invalidate = useInvalidate();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    // Sayfa numarası hesap filtresine bağlı tutulur; filtre değişince 1. sayfaya dönülür.
    const [pager, setPager] = useState<{ account: number | null; page: number }>({ account: null, page: 1 });
    const [form, setForm] = useState(emptyForm());
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);
    // Aynı fişin yeniden denenmesi (ör. ağ hatası) sunucuda ikinci kayıt açmasın.
    const submitKey = useRef(newIdempotencyKey());
    const amountRef = useRef<HTMLInputElement | null>(null);
    const formRef = useRef<HTMLFormElement | null>(null);

    const wantsNew = searchParams.has("yeni");
    const accountFilter = searchParams.get("hesap") ? Number(searchParams.get("hesap")) : null;
    const page = pager.account === accountFilter ? pager.page : 1;
    const setPage = (p: number) => setPager({ account: accountFilter, page: p });

    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));
    const list = useApi(["ledger", "transactions", { page, account: accountFilter }], async () => {
        const res = await api.get<{ data: Transaction[]; meta: Meta }>("/transactions", {
            params: { page, account_id: accountFilter ?? undefined },
        });
        return res.data;
    }, { keepPrevious: true });

    const accountList = accounts.data ?? [];
    const filteredAccount = accountList.find((a) => a.id === accountFilter);
    const defaultAccountId = String(filteredAccount?.id ?? accountList[0]?.id ?? "");
    // Fişte hesap seçilmediyse varsayılan hesap kullanılır.
    const formAccountId = form.account_id || defaultAccountId;
    const selectedAccount = accountList.find((a) => String(a.id) === formAccountId);
    const formCurrency = selectedAccount?.currency ?? currency;

    // Hesaplar yüklenince fiş varsayılan hesapla açılır.

    // "Yeni kayıt" kısayolundan gelindiyse tutar alanına odaklan.
    useEffect(() => {
        if (wantsNew) {
            formRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
            amountRef.current?.focus({ preventScroll: true });
        }
    }, [wantsNew]);

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const reset = () => { setForm(emptyForm(defaultAccountId)); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        // Tutar metin olarak gider: "0.1" kayan noktaya çevrilip bozulmaz.
        const payload = {
            ...form,
            amount: form.amount.trim(),
            category_id: Number(form.category_id),
            account_id: formAccountId ? Number(formAccountId) : undefined,
        };
        try {
            if (editId) {
                await api.put(`/transactions/${editId}`, payload);
                toast.success(t("toast.updated"));
            } else {
                await api.post("/transactions", payload, idempotent(submitKey.current));
                submitKey.current = newIdempotencyKey();
                toast.success(t("toast.added"));
            }
            reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? t("toast.updateFailed") : t("toast.addFailed")));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm(t("toast.confirmDelete"))) return;
        try {
            await api.delete(`/transactions/${id}`);
            toast.success(t("toast.deleted"));
            if (editId === id) reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    const startEdit = (tx: Transaction) => {
        setForm({
            account_id: String(tx.account_id),
            category_id: String(tx.category_id),
            type: tx.type,
            amount: String(tx.amount),
            date: tx.date.slice(0, 10),
            description: tx.description ?? "",
        });
        setEditId(tx.id);
        formRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
        amountRef.current?.focus({ preventScroll: true });
    };

    const meta = list.data?.meta;

    return (
        <div className="settle">
            <PageHeader
                title={t("title")}
                note={
                    filteredAccount ? (
                        <>
                            {t.rich("note.filtered", {
                                name: filteredAccount.name,
                                b: (c) => <strong className="font-semibold text-ink">{c}</strong>,
                            })}{" "}
                            <Link href="/transactions" className="inline-flex items-center gap-0.5 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                <X size={13} aria-hidden /> {t("note.clearFilter")}
                            </Link>
                        </>
                    ) : meta ? t("note.total", { total: meta.total }) : t("note.default")
                }
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label={t("ledger.label")} className="order-2 lg:order-1">
                    {list.loading && <LoadingState rows={8} />}
                    {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                    {list.data && !list.loading && (
                        list.data.data.length === 0 ? (
                            <EmptyState title={t("ledger.emptyTitle")} hint={t("ledger.emptyHint")} />
                        ) : (
                            <>
                                <div className="overflow-hidden rounded-[4px] border border-rule bg-sheet">
                                    <table className="w-full text-sm">
                                        <caption className="sr-only">{t("ledger.caption", { page: meta?.current_page ?? 1 })}</caption>
                                        <thead>
                                            <tr className="border-b border-ink text-left text-xs font-semibold text-ink-2">
                                                <th scope="col" className="hidden w-24 py-2.5 pl-6 font-semibold sm:table-cell">{t("ledger.date")}</th>
                                                <th scope="col" className="py-2.5 pr-3 pl-5 font-semibold sm:pl-0">{t("ledger.description")}</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">{t("ledger.income")}</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">{t("ledger.expense")}</th>
                                                <th scope="col" className="py-2.5 pr-3 text-right font-semibold sm:hidden">{t("ledger.amount")}</th>
                                                <th scope="col" className="w-[4.5rem] py-2.5 pr-2"><span className="sr-only">{t("ledger.actions")}</span></th>
                                            </tr>
                                        </thead>
                                        <tbody className="margin-rule">
                                            {list.data.data.map((tx) => (
                                                <tr
                                                    key={tx.id}
                                                    className={`group border-b border-rule last:border-0 transition-colors hover:bg-paper ${editId === tx.id ? "bg-accent-wash" : ""}`}
                                                >
                                                    <td className="figures hidden py-2.5 pl-6 align-top whitespace-nowrap text-ink-2 sm:table-cell">
                                                        {formatDate(tx.date, locale).replace(/ \d{4}$/, "")}
                                                    </td>
                                                    <td className="max-w-0 py-2.5 pr-3 pl-5 align-top sm:pl-0">
                                                        <span className="block truncate text-ink">{tx.description || tx.category || "-"}</span>
                                                        <span className="block truncate text-xs text-ink-3">
                                                            <span className="figures sm:hidden">{formatDate(tx.date, locale).replace(/ \d{4}$/, "")}{tx.description ? " · " : ""}</span>
                                                            {[tx.description && tx.category, !filteredAccount && accountList.length > 1 && tx.account].filter(Boolean).join(" · ")}
                                                        </span>
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {tx.type === "income" && <Amount value={tx.amount} kind="income" currency={tx.currency} locale={locale} />}
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {tx.type === "expense" && <Amount value={tx.amount} kind="expense" currency={tx.currency} locale={locale} />}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right align-top sm:hidden">
                                                        <Amount value={tx.amount} kind={tx.type} currency={tx.currency} locale={locale} />
                                                    </td>
                                                    <td className="py-1.5 pr-2 text-right align-top whitespace-nowrap">
                                                        <button
                                                            onClick={() => startEdit(tx)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-paper-2 hover:text-ink"
                                                            title={t("ledger.edit")}
                                                        >
                                                            <Pencil size={15} aria-hidden /><span className="sr-only">{t("ledger.editItem", { item: tx.description || tx.category || "" })}</span>
                                                        </button>
                                                        <button
                                                            onClick={() => handleDelete(tx.id)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-danger-wash hover:text-danger"
                                                            title={t("ledger.delete")}
                                                        >
                                                            <Trash2 size={15} aria-hidden /><span className="sr-only">{t("ledger.deleteItem", { item: tx.description || tx.category || "" })}</span>
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {meta && meta.last_page > 1 && (
                                    <nav aria-label={t("pagination.label")} className="mt-4 flex items-center justify-between gap-3 text-sm">
                                        <Button variant="quiet" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                                            <ChevronLeft size={16} aria-hidden /> {t("pagination.previous")}
                                        </Button>
                                        <span className="figures text-ink-2">{t("pagination.pageOf", { current: meta.current_page, last: meta.last_page })}</span>
                                        <Button variant="quiet" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>
                                            {t("pagination.next")} <ChevronRight size={16} aria-hidden />
                                        </Button>
                                    </nav>
                                )}
                            </>
                        )
                    )}
                </section>

                {/* Kayıt fişi */}
                <form
                    ref={formRef}
                    onSubmit={handleSubmit}
                    aria-labelledby="fis-baslik"
                    className="order-1 h-fit scroll-mt-20 rounded-[4px] border border-rule-strong bg-sheet shadow-[0_10px_30px_-18px_rgb(0_0_0/0.35)] lg:sticky lg:top-10 lg:order-2"
                >
                    <div className="flex items-baseline justify-between border-b border-dashed border-rule-strong px-4 py-3">
                        <h2 id="fis-baslik" className="font-serif text-lg font-semibold">{editId ? t("form.editTitle") : t("form.title")}</h2>
                        {editId && <span className="figures text-xs text-ink-3">{t("form.number", { id: editId })}</span>}
                    </div>
                    <div className="space-y-4 p-4">
                        <fieldset className="grid grid-cols-2 rounded-[3px] border border-rule-strong p-0.5">
                            <legend className="sr-only">{t("form.typeLegend")}</legend>
                            {[{ v: "expense", l: t("form.expense") }, { v: "income", l: t("form.income") }].map((o) => (
                                <label
                                    key={o.v}
                                    className={`cursor-pointer rounded-[2px] py-1.5 text-center text-sm transition-colors has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent ${
                                        form.type === o.v ? "bg-ink font-semibold text-paper" : "text-ink-2 hover:text-ink"
                                    }`}
                                >
                                    <input type="radio" name="type" value={o.v} checked={form.type === o.v} onChange={change} className="sr-only" />
                                    {o.l}
                                </label>
                            ))}
                        </fieldset>
                        {accountList.length > 1 && (
                            <label className={labelClass}>{t("form.account")}
                                <select name="account_id" value={formAccountId} onChange={change} required className={fieldClass}>
                                    {accountList.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                </select>
                            </label>
                        )}
                        <label className={labelClass}>{t("form.amount", { currency: formCurrency })}
                            <input
                                ref={amountRef}
                                name="amount"
                                value={form.amount}
                                onChange={change}
                                type="number"
                                inputMode="decimal"
                                min={0.01}
                                step={0.01}
                                required
                                placeholder={t("form.amountPlaceholder")}
                                className={`${fieldClass} figures font-serif text-2xl font-semibold`}
                            />
                        </label>
                        <label className={labelClass}>{t("form.category")}
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">{t("form.categoryPlaceholder")}</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>{t("form.date")}
                            <input name="date" value={form.date} onChange={change} type="date" required className={fieldClass} />
                        </label>
                        <label className={labelClass}>{t("form.description")} <span className="font-normal text-ink-3">{t("form.optional")}</span>
                            <input name="description" value={form.description} onChange={change} maxLength={255} placeholder={t("form.descriptionPlaceholder")} className={fieldClass} />
                        </label>
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? t("form.saving") : editId ? t("form.update") : t("form.submit")}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={reset}>{t("form.cancel")}</Button>}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
};

export default Transactions;
