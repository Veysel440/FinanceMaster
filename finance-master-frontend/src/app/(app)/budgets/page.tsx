"use client";

import React, { useMemo, useState } from "react";
import { Pencil, Trash2 } from "lucide-react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Budget, Category } from "@/api/types";
import { BudgetBar } from "@/components/Charts";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatMoney, formatMonth, isoDate } from "@/utils/format";

const thisMonth = () => isoDate(new Date()).slice(0, 7);
const emptyForm = () => ({ category_id: "", amount: "", month: thisMonth() });

/** Ayın ne kadarı geçti (0–1); geçmiş aylar için 1, gelecek aylar için 0. */
function progressFor(month: string) {
    const now = new Date();
    const current = thisMonth();
    if (month < current) return 1;
    if (month > current) return 0;
    return now.getDate() / new Date(now.getFullYear(), now.getMonth() + 1, 0).getDate();
}

const Budgets = () => {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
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

    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), currency, locale);

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const reset = () => { setForm(emptyForm()); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload = { category_id: Number(form.category_id), amount: Number(form.amount), month: form.month };
        try {
            if (editId) {
                await api.put(`/budgets/${editId}`, payload);
                toast.success("Bütçe güncellendi.");
            } else {
                await api.post("/budgets", payload);
                toast.success("Bütçe eklendi.");
            }
            reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? "Bütçe güncellenemedi." : "Bütçe eklenemedi."));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm("Bu bütçeyi silmek istediğine emin misin?")) return;
        try {
            await api.delete(`/budgets/${id}`);
            toast.success("Bütçe silindi.");
            if (editId === id) reset();
            await invalidate("ledger");
        } catch (err) {
            toast.error(errorMessage(err, "Bütçe silinemedi."));
        }
    };

    const startEdit = (b: Budget) => {
        setForm({ category_id: String(b.category_id), amount: String(b.amount), month: b.month.slice(0, 7) });
        setEditId(b.id);
    };

    return (
        <div className="settle">
            <PageHeader
                title="Bütçeler"
                note="Her kategori için aylık sınır. Kesik turuncu çizgi ayın geçen kısmını gösterir; mürekkep onu geçtiyse harcama hızlı gidiyor. %80 ve %100'de bildirim gönderilir."
            />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label="Bütçe listesi">
                    {budgets.loading && <LoadingState rows={5} />}
                    {budgets.error && <ErrorState message={budgets.error} onRetry={budgets.reload} />}
                    {budgets.data && !budgets.loading && (
                        groups.length === 0 ? (
                            <EmptyState title="Henüz bütçe yok" hint="Market veya eğlence gibi sık harcadığın bir kategori seç, aylık sınır koy. Sınıra yaklaşınca haber veririz." />
                        ) : (
                            <div className="space-y-8">
                                {groups.map(([month, items]) => {
                                    const progress = progressFor(month);
                                    const totalLimit = items.reduce((s, b) => s + Number(b.amount), 0);
                                    const totalSpent = items.reduce((s, b) => s + Number(b.status?.spent ?? 0), 0);
                                    return (
                                        <section key={month} aria-labelledby={`ay-${month}`}>
                                            <div className="mb-2 flex flex-wrap items-baseline justify-between gap-2 border-b border-ink pb-1.5">
                                                <h2 id={`ay-${month}`} className="font-serif text-xl font-semibold">{formatMonth(month, locale)}</h2>
                                                <span className="figures text-sm text-ink-2">
                                                    {money(totalSpent)} / {money(totalLimit)}
                                                </span>
                                            </div>
                                            <ul>
                                                {items.map((b) => {
                                                    const limit = Number(b.amount);
                                                    const spent = Number(b.status?.spent ?? 0);
                                                    const exceeded = b.status?.status === "exceeded";
                                                    const near = !exceeded && limit > 0 && spent / limit >= 0.8;
                                                    return (
                                                        <li key={b.id} className={`border-b border-rule py-4 ${editId === b.id ? "bg-accent-wash/60" : ""}`}>
                                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                                <span className="font-medium text-ink">{b.category ?? "-"}</span>
                                                                {exceeded && <Tag tone="bad">Aşıldı</Tag>}
                                                                {near && <Tag tone="accent">%80 geçti</Tag>}
                                                                <span className="ml-auto flex gap-0.5">
                                                                    <button
                                                                        onClick={() => startEdit(b)}
                                                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink"
                                                                        title="Düzenle"
                                                                    >
                                                                        <Pencil size={15} aria-hidden /><span className="sr-only">Düzenle: {b.category}</span>
                                                                    </button>
                                                                    <button
                                                                        onClick={() => handleDelete(b.id)}
                                                                        className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger"
                                                                        title="Sil"
                                                                    >
                                                                        <Trash2 size={15} aria-hidden /><span className="sr-only">Sil: {b.category}</span>
                                                                    </button>
                                                                </span>
                                                            </div>
                                                            {b.status ? (
                                                                <>
                                                                    <div className="mt-2.5">
                                                                        <BudgetBar spent={spent} limit={limit} monthProgress={progress < 1 ? progress : undefined} label={`${b.category ?? "Bütçe"} kullanımı`} />
                                                                    </div>
                                                                    <div className="figures mt-2 flex flex-wrap justify-between gap-2 text-sm">
                                                                        <span className="text-ink-2">
                                                                            <span className="text-ink">{money(spent)}</span> harcandı · sınır {money(limit)}
                                                                        </span>
                                                                        <span className={exceeded ? "font-semibold text-danger" : "text-ink-2"}>
                                                                            {exceeded ? `${money(b.status.remaining)} aşıldı` : `${money(b.status.remaining)} kaldı`}
                                                                        </span>
                                                                    </div>
                                                                </>
                                                            ) : (
                                                                <p className="figures mt-2 text-sm text-ink-2">Sınır: {money(limit)}</p>
                                                            )}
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
                        {editId ? "Bütçeyi düzelt" : "Yeni bütçe"}
                    </h2>
                    <div className="space-y-4 p-4">
                        <label className={labelClass}>Kategori
                            <select name="category_id" value={form.category_id} onChange={change} required className={fieldClass}>
                                <option value="">Kategori seç…</option>
                                {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </select>
                        </label>
                        <label className={labelClass}>Aylık sınır ({currency})
                            <input name="amount" type="number" inputMode="decimal" min={0.01} step={0.01} value={form.amount} onChange={change} required placeholder="0,00" className={`${fieldClass} figures`} />
                        </label>
                        <label className={labelClass}>Ay
                            <input name="month" type="month" value={form.month} onChange={change} required className={fieldClass} />
                        </label>
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? "Kaydediliyor…" : editId ? "Güncelle" : "Bütçe koy"}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={reset}>Vazgeç</Button>}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
};

export default Budgets;
