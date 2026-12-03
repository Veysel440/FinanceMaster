import React, { useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "../api/axios";
import type { Budget, Category } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { formatMoney, formatMonth, isoDate } from "../utils/format";

const thisMonth = () => isoDate(new Date()).slice(0, 7);
const emptyForm = () => ({ category_id: "", amount: "", month: thisMonth() });
const field = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

const Budgets = () => {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [form, setForm] = useState(emptyForm());
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const categories = useApi(async () => unwrap<Category[]>(await api.get("/categories")));
    const budgets = useApi(async () => unwrap<Budget[]>(await api.get("/budgets")));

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
            await budgets.reload();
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
            await budgets.reload();
        } catch (err) {
            toast.error(errorMessage(err, "Bütçe silinemedi."));
        }
    };

    const startEdit = (b: Budget) => {
        setForm({ category_id: String(b.category_id), amount: String(b.amount), month: b.month.slice(0, 7) });
        setEditId(b.id);
    };

    return (
        <div className="mx-auto grid max-w-5xl gap-6 p-4 lg:grid-cols-[1fr_320px]">
            <section>
                <h1 className="mb-3 text-2xl font-bold">Bütçeler</h1>
                {budgets.loading && <LoadingState />}
                {budgets.error && <ErrorState message={budgets.error} onRetry={budgets.reload} />}
                {budgets.data && !budgets.loading && (
                    budgets.data.length === 0 ? (
                        <EmptyState title="Henüz bütçe yok" hint="Bir kategori için aylık harcama sınırı belirle." />
                    ) : (
                        <ul className="space-y-3">
                            {budgets.data.map((b) => {
                                const limit = Number(b.amount);
                                const spent = Number(b.status?.spent ?? 0);
                                const ratio = limit > 0 ? Math.min(spent / limit, 1) : 0;
                                const exceeded = b.status?.status === "exceeded";
                                return (
                                    <li key={b.id} className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                                        <div className="flex flex-wrap items-baseline justify-between gap-2">
                                            <div>
                                                <span className="font-semibold">{b.category ?? "-"}</span>
                                                <span className="ml-2 text-sm opacity-70">{formatMonth(b.month, locale)}</span>
                                            </div>
                                            <div className="flex gap-3 text-sm">
                                                <button className="text-blue-600 dark:text-blue-400" onClick={() => startEdit(b)}>Düzenle</button>
                                                <button className="text-red-600 dark:text-red-400" onClick={() => handleDelete(b.id)}>Sil</button>
                                            </div>
                                        </div>
                                        {b.status ? (
                                            <>
                                                <div
                                                    className="mt-2 h-2 overflow-hidden rounded bg-gray-200 dark:bg-gray-700"
                                                    role="progressbar"
                                                    aria-valuemin={0}
                                                    aria-valuemax={100}
                                                    aria-valuenow={Math.round(ratio * 100)}
                                                    aria-label="Bütçe kullanımı"
                                                >
                                                    <div
                                                        className={`h-full ${exceeded ? "bg-red-600" : ratio > 0.8 ? "bg-amber-500" : "bg-green-600"}`}
                                                        style={{ width: `${ratio * 100}%` }}
                                                    />
                                                </div>
                                                <div className="mt-1 flex justify-between text-sm tabular-nums">
                                                    <span>{formatMoney(spent, currency, locale)} / {formatMoney(limit, currency, locale)}</span>
                                                    <span className={exceeded ? "font-semibold text-red-700 dark:text-red-400" : "opacity-80"}>
                                                        {exceeded
                                                            ? `${formatMoney(Math.abs(Number(b.status.remaining)), currency, locale)} aşıldı`
                                                            : `${formatMoney(b.status.remaining, currency, locale)} kaldı`}
                                                    </span>
                                                </div>
                                            </>
                                        ) : (
                                            <p className="mt-2 text-sm opacity-70">Limit: {formatMoney(limit, currency, locale)}</p>
                                        )}
                                    </li>
                                );
                            })}
                        </ul>
                    )
                )}
            </section>

            <form onSubmit={handleSubmit} className="flex h-fit flex-col gap-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <h2 className="font-semibold">{editId ? "Bütçeyi düzenle" : "Yeni bütçe"}</h2>
                <label className="text-sm">Kategori
                    <select name="category_id" value={form.category_id} onChange={change} required className={field}>
                        <option value="">Kategori seç…</option>
                        {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </select>
                </label>
                <label className="text-sm">Aylık limit ({currency})
                    <input name="amount" type="number" min={0.01} step={0.01} value={form.amount} onChange={change} required className={field} />
                </label>
                <label className="text-sm">Ay
                    <input name="month" type="month" value={form.month} onChange={change} required className={field} />
                </label>
                <div className="flex gap-2">
                    <button type="submit" disabled={saving} className="flex-1 rounded bg-blue-600 px-4 py-2 text-white disabled:opacity-60">
                        {saving ? "Kaydediliyor…" : editId ? "Güncelle" : "Ekle"}
                    </button>
                    {editId && <button type="button" onClick={reset} className="rounded border px-3 dark:border-gray-600">İptal</button>}
                </div>
            </form>
        </div>
    );
};

export default Budgets;
