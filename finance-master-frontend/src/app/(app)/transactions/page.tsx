"use client";

import React, { useEffect, useRef, useState } from "react";
import { useSearchParams } from "next/navigation";
import Link from "next/link";
import { ChevronLeft, ChevronRight, Pencil, Trash2, X } from "lucide-react";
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
                toast.success("İşlem güncellendi.");
            } else {
                await api.post("/transactions", payload, idempotent(submitKey.current));
                submitKey.current = newIdempotencyKey();
                toast.success("İşlem eklendi.");
            }
            reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? "İşlem güncellenemedi." : "İşlem eklenemedi."));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm("Bu işlemi silmek istediğine emin misin?")) return;
        try {
            await api.delete(`/transactions/${id}`);
            toast.success("İşlem silindi.");
            if (editId === id) reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, "İşlem silinemedi."));
        }
    };

    const startEdit = (t: Transaction) => {
        setForm({
            account_id: String(t.account_id),
            category_id: String(t.category_id),
            type: t.type,
            amount: String(t.amount),
            date: t.date.slice(0, 10),
            description: t.description ?? "",
        });
        setEditId(t.id);
        formRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
        amountRef.current?.focus({ preventScroll: true });
    };

    const meta = list.data?.meta;

    return (
        <div className="settle">
            <PageHeader
                title="İşlemler"
                note={
                    filteredAccount ? (
                        <>
                            Yalnızca <strong className="font-semibold text-ink">{filteredAccount.name}</strong> kayıtları gösteriliyor.{" "}
                            <Link href="/transactions" className="inline-flex items-center gap-0.5 underline decoration-rule-strong underline-offset-2 hover:text-ink">
                                <X size={13} aria-hidden /> Filtreyi kaldır
                            </Link>
                        </>
                    ) : meta ? `Defterde ${meta.total} kayıt var. En yenisi en üstte.` : "Gelir ve giderlerinin defteri."
                }
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label="İşlem defteri" className="order-2 lg:order-1">
                    {list.loading && <LoadingState rows={8} />}
                    {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                    {list.data && !list.loading && (
                        list.data.data.length === 0 ? (
                            <EmptyState title="Defter henüz boş" hint="Kayıt fişinden ilk gelir veya giderini yaz; maaş, kira gibi düzenli kalemlerle başlamak iyi bir başlangıç." />
                        ) : (
                            <>
                                <div className="overflow-hidden rounded-[4px] border border-rule bg-sheet">
                                    <table className="w-full text-sm">
                                        <caption className="sr-only">İşlemler, sayfa {meta?.current_page}</caption>
                                        <thead>
                                            <tr className="border-b border-ink text-left text-xs font-semibold text-ink-2">
                                                <th scope="col" className="hidden w-24 py-2.5 pl-6 font-semibold sm:table-cell">Tarih</th>
                                                <th scope="col" className="py-2.5 pr-3 pl-5 font-semibold sm:pl-0">Açıklama</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">Gelir</th>
                                                <th scope="col" className="hidden py-2.5 pr-3 text-right font-semibold sm:table-cell">Gider</th>
                                                <th scope="col" className="py-2.5 pr-3 text-right font-semibold sm:hidden">Tutar</th>
                                                <th scope="col" className="w-[4.5rem] py-2.5 pr-2"><span className="sr-only">Eylemler</span></th>
                                            </tr>
                                        </thead>
                                        <tbody className="margin-rule">
                                            {list.data.data.map((t) => (
                                                <tr
                                                    key={t.id}
                                                    className={`group border-b border-rule last:border-0 transition-colors hover:bg-paper ${editId === t.id ? "bg-accent-wash" : ""}`}
                                                >
                                                    <td className="figures hidden py-2.5 pl-6 align-top whitespace-nowrap text-ink-2 sm:table-cell">
                                                        {formatDate(t.date, locale).replace(/ \d{4}$/, "")}
                                                    </td>
                                                    <td className="max-w-0 py-2.5 pr-3 pl-5 align-top sm:pl-0">
                                                        <span className="block truncate text-ink">{t.description || t.category || "-"}</span>
                                                        <span className="block truncate text-xs text-ink-3">
                                                            <span className="figures sm:hidden">{formatDate(t.date, locale).replace(/ \d{4}$/, "")}{t.description ? " · " : ""}</span>
                                                            {[t.description && t.category, !filteredAccount && accountList.length > 1 && t.account].filter(Boolean).join(" · ")}
                                                        </span>
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {t.type === "income" && <Amount value={t.amount} kind="income" currency={t.currency} locale={locale} />}
                                                    </td>
                                                    <td className="hidden py-2.5 pr-3 text-right align-top sm:table-cell">
                                                        {t.type === "expense" && <Amount value={t.amount} kind="expense" currency={t.currency} locale={locale} />}
                                                    </td>
                                                    <td className="py-2.5 pr-3 text-right align-top sm:hidden">
                                                        <Amount value={t.amount} kind={t.type} currency={t.currency} locale={locale} />
                                                    </td>
                                                    <td className="py-1.5 pr-2 text-right align-top whitespace-nowrap">
                                                        <button
                                                            onClick={() => startEdit(t)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-paper-2 hover:text-ink"
                                                            title="Düzenle"
                                                        >
                                                            <Pencil size={15} aria-hidden /><span className="sr-only">Düzenle: {t.description || t.category}</span>
                                                        </button>
                                                        <button
                                                            onClick={() => handleDelete(t.id)}
                                                            className="rounded-[3px] p-1.5 text-ink-3 transition-colors hover:bg-danger-wash hover:text-danger"
                                                            title="Sil"
                                                        >
                                                            <Trash2 size={15} aria-hidden /><span className="sr-only">Sil: {t.description || t.category}</span>
                                                        </button>
                                                    </td>
                                                </tr>
                                            ))}
                                        </tbody>
                                    </table>
                                </div>
                                {meta && meta.last_page > 1 && (
                                    <nav aria-label="Sayfalama" className="mt-4 flex items-center justify-between gap-3 text-sm">
                                        <Button variant="quiet" disabled={page <= 1} onClick={() => setPage(page - 1)}>
                                            <ChevronLeft size={16} aria-hidden /> Önceki
                                        </Button>
                                        <span className="figures text-ink-2">Sayfa {meta.current_page} / {meta.last_page}</span>
                                        <Button variant="quiet" disabled={page >= meta.last_page} onClick={() => setPage(page + 1)}>
                                            Sonraki <ChevronRight size={16} aria-hidden />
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
                        <h2 id="fis-baslik" className="font-serif text-lg font-semibold">{editId ? "Kaydı düzelt" : "Kayıt fişi"}</h2>
                        {editId && <span className="figures text-xs text-ink-3">No. {editId}</span>}
                    </div>
                    <div className="space-y-4 p-4">
                        <fieldset className="grid grid-cols-2 rounded-[3px] border border-rule-strong p-0.5">
                            <legend className="sr-only">İşlem türü</legend>
                            {[{ v: "expense", l: "Gider" }, { v: "income", l: "Gelir" }].map((o) => (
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
                            <label className={labelClass}>Hesap
                                <select name="account_id" value={formAccountId} onChange={change} required className={fieldClass}>
                                    {accountList.map((a) => <option key={a.id} value={a.id}>{a.name} · {a.currency}</option>)}
                                </select>
                            </label>
                        )}
                        <label className={labelClass}>Tutar ({formCurrency})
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
                                placeholder="0,00"
                                className={`${fieldClass} figures font-serif text-2xl font-semibold`}
                            />
                        </label>
                        <label className={labelClass}>Kategori
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">Kategori seç…</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>Tarih
                            <input name="date" value={form.date} onChange={change} type="date" required className={fieldClass} />
                        </label>
                        <label className={labelClass}>Açıklama <span className="font-normal text-ink-3">(isteğe bağlı)</span>
                            <input name="description" value={form.description} onChange={change} maxLength={255} placeholder="ör. Haftalık alışveriş" className={fieldClass} />
                        </label>
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? "Kaydediliyor…" : editId ? "Güncelle" : "Deftere yaz"}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={reset}>Vazgeç</Button>}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
};

export default Transactions;
