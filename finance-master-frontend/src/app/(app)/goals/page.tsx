"use client";

import React, { useState } from "react";
import { Pencil, Trash2 } from "lucide-react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Goal } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { formatDate, formatMoney, isoDate } from "@/utils/format";

const emptyForm = { title: "", target_amount: "", current_amount: "", end_date: "" };

const tomorrow = () => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return isoDate(d);
};

/** Bugünden son tarihe kalan ay sayısı (en az 1). */
function monthsLeft(endDate: string) {
    const end = new Date(endDate);
    const now = new Date();
    const months = (end.getFullYear() - now.getFullYear()) * 12 + (end.getMonth() - now.getMonth()) + (end.getDate() >= now.getDate() ? 0 : -1);
    return Math.max(1, months);
}

const Goals = () => {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [form, setForm] = useState(emptyForm);
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const goals = useApi(["goals"], async () => unwrap<Goal[]>(await api.get("/goals")));
    const invalidate = useInvalidate();
    const money = (v: number | string) => formatMoney(Math.abs(Number(v)), currency, locale);

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const reset = () => { setForm(emptyForm); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload = {
            title: form.title,
            target_amount: Number(form.target_amount),
            current_amount: form.current_amount === "" ? 0 : Number(form.current_amount),
            end_date: form.end_date,
        };
        try {
            if (editId) {
                await api.put(`/goals/${editId}`, payload);
                toast.success("Hedef güncellendi.");
            } else {
                await api.post("/goals", payload);
                toast.success("Hedef eklendi.");
            }
            reset();
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, editId ? "Hedef güncellenemedi." : "Hedef eklenemedi."));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm("Bu hedefi silmek istediğine emin misin?")) return;
        try {
            await api.delete(`/goals/${id}`);
            toast.success("Hedef silindi.");
            if (editId === id) reset();
            await invalidate("goals");
        } catch (err) {
            toast.error(errorMessage(err, "Hedef silinemedi."));
        }
    };

    const startEdit = (g: Goal) => {
        setForm({
            title: g.title,
            target_amount: String(g.target_amount),
            current_amount: String(g.current_amount),
            end_date: g.end_date.slice(0, 10),
        });
        setEditId(g.id);
    };

    return (
        <div className="settle">
            <PageHeader title="Hedefler" note="Biriktirmek istediğin tutarlar. Kalan süreye göre ayda ne kadar ayırman gerektiğini hesaplarız." />

            <div className="grid gap-8 lg:grid-cols-[minmax(0,1fr)_20rem]">
                <section aria-label="Hedef listesi">
                    {goals.loading && <LoadingState rows={4} />}
                    {goals.error && <ErrorState message={goals.error} onRetry={goals.reload} />}
                    {goals.data && !goals.loading && (
                        goals.data.length === 0 ? (
                            <EmptyState title="Henüz hedef yok" hint="Acil durum fonu, bir seyahat ya da yeni bir cihaz: tutarı ve tarihi yaz, ilerlemeyi burada izle." />
                        ) : (
                            <ul className="space-y-4">
                                {goals.data.map((g) => {
                                    const pct = Math.min(Math.max(Number(g.progress) || 0, 0), 100);
                                    const done = g.status === "completed";
                                    const left = Math.max(Number(g.target_amount) - Number(g.current_amount), 0);
                                    const months = monthsLeft(g.end_date);
                                    return (
                                        <li key={g.id} className={`rounded-[4px] border border-rule bg-sheet p-5 ${editId === g.id ? "ring-2 ring-accent" : ""}`}>
                                            <div className="flex flex-wrap items-start gap-x-3 gap-y-1">
                                                <h2 className="font-serif text-xl font-semibold text-ink">{g.title}</h2>
                                                {done && <Tag tone="good">Tamamlandı</Tag>}
                                                <span className="ml-auto flex gap-0.5">
                                                    <button onClick={() => startEdit(g)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink" title="Düzenle">
                                                        <Pencil size={15} aria-hidden /><span className="sr-only">Düzenle: {g.title}</span>
                                                    </button>
                                                    <button onClick={() => handleDelete(g.id)} className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" title="Sil">
                                                        <Trash2 size={15} aria-hidden /><span className="sr-only">Sil: {g.title}</span>
                                                    </button>
                                                </span>
                                            </div>

                                            <div className="mt-4 flex items-end justify-between gap-4">
                                                <p className="figures font-serif text-[1.75rem] leading-none font-semibold text-ink">
                                                    {money(g.current_amount)}
                                                    <span className="ml-2 font-sans text-sm font-normal text-ink-3">/ {money(g.target_amount)}</span>
                                                </p>
                                                <span className="figures text-sm font-semibold text-ink-2">%{Math.round(pct)}</span>
                                            </div>

                                            <div
                                                className="mt-3 h-3 overflow-hidden rounded-[2px] bg-paper-2"
                                                role="progressbar"
                                                aria-valuemin={0}
                                                aria-valuemax={100}
                                                aria-valuenow={Math.round(pct)}
                                                aria-label={`${g.title} ilerlemesi`}
                                            >
                                                <div className={`h-full ${done ? "bg-income" : "bg-ink"}`} style={{ width: `${pct}%` }} />
                                            </div>

                                            <p className="figures mt-3 text-sm text-ink-2">
                                                {done ? (
                                                    <>Hedefe ulaştın. Son tarih {formatDate(g.end_date, locale)} idi.</>
                                                ) : (
                                                    <>
                                                        <span className="text-ink">{money(left)}</span> kaldı · son tarih {formatDate(g.end_date, locale)} ·{" "}
                                                        ayda <span className="font-semibold text-ink">{money(left / months)}</span> ayırırsan yetişir
                                                    </>
                                                )}
                                            </p>
                                        </li>
                                    );
                                })}
                            </ul>
                        )
                    )}
                </section>

                <form onSubmit={handleSubmit} aria-labelledby="hedef-form-baslik" className="h-fit rounded-[4px] border border-rule-strong bg-sheet lg:sticky lg:top-10">
                    <h2 id="hedef-form-baslik" className="border-b border-dashed border-rule-strong px-4 py-3 font-serif text-lg font-semibold">
                        {editId ? "Hedefi düzelt" : "Yeni hedef"}
                    </h2>
                    <div className="space-y-4 p-4">
                        <label className={labelClass}>Başlık
                            <input name="title" value={form.title} onChange={change} maxLength={255} required placeholder="ör. Acil durum fonu" className={fieldClass} />
                        </label>
                        <label className={labelClass}>Hedef tutar ({currency})
                            <input name="target_amount" type="number" inputMode="decimal" min={0.01} step={0.01} value={form.target_amount} onChange={change} required placeholder="0,00" className={`${fieldClass} figures`} />
                        </label>
                        <label className={labelClass}>Şu ana kadar biriken
                            <input name="current_amount" type="number" inputMode="decimal" min={0} step={0.01} value={form.current_amount} onChange={change} placeholder="0,00" className={`${fieldClass} figures`} />
                        </label>
                        <label className={labelClass}>Son tarih
                            <input name="end_date" type="date" min={tomorrow()} value={form.end_date} onChange={change} required className={fieldClass} />
                        </label>
                        <div className="flex gap-2 pt-1">
                            <Button type="submit" disabled={saving} className="flex-1">
                                {saving ? "Kaydediliyor…" : editId ? "Güncelle" : "Hedef ekle"}
                            </Button>
                            {editId && <Button type="button" variant="quiet" onClick={reset}>Vazgeç</Button>}
                        </div>
                    </div>
                </form>
            </div>
        </div>
    );
};

export default Goals;
