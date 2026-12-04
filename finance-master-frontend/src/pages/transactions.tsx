import React, { useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "../api/axios";
import type { Category, Transaction } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { formatDate, formatMoney, isoDate } from "../utils/format";

type Meta = { current_page: number; last_page: number; total: number };

const emptyForm = () => ({ category_id: "", type: "expense", amount: "", date: isoDate(new Date()), description: "" });
const field = "rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

const Transactions = () => {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [page, setPage] = useState(1);
    const [form, setForm] = useState(emptyForm());
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const categories = useApi(async () => unwrap<Category[]>(await api.get("/categories")));
    const list = useApi(async () => {
        const res = await api.get<{ data: Transaction[]; meta: Meta }>("/transactions", { params: { page } });
        return res.data;
    }, [page]);

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) =>
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const reset = () => { setForm(emptyForm()); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload = { ...form, amount: Number(form.amount), category_id: Number(form.category_id) };
        try {
            if (editId) {
                await api.put(`/transactions/${editId}`, payload);
                toast.success("İşlem güncellendi.");
            } else {
                await api.post("/transactions", payload);
                toast.success("İşlem eklendi.");
            }
            reset();
            await list.reload();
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
            await list.reload();
        } catch (err) {
            toast.error(errorMessage(err, "İşlem silinemedi."));
        }
    };

    const startEdit = (t: Transaction) => {
        setForm({
            category_id: String(t.category_id),
            type: t.type,
            amount: String(t.amount),
            date: t.date.slice(0, 10),
            description: t.description ?? "",
        });
        setEditId(t.id);
    };

    return (
        <div className="mx-auto grid max-w-5xl gap-6 p-4 lg:grid-cols-[1fr_320px]">
            <section>
                <h1 className="mb-3 text-2xl font-bold">İşlemler</h1>
                {list.loading && <LoadingState />}
                {list.error && <ErrorState message={list.error} onRetry={list.reload} />}
                {list.data && !list.loading && (
                    list.data.data.length === 0 ? (
                        <EmptyState title="Henüz işlem yok" hint="Sağdaki formdan ilk gelir veya giderini ekle." />
                    ) : (
                        <>
                            <ul className="divide-y rounded-lg bg-white shadow-sm dark:divide-gray-700 dark:bg-gray-800">
                                {list.data.data.map((t) => (
                                    <li key={t.id} className="flex items-center justify-between gap-3 p-3">
                                        <div className="min-w-0">
                                            <div className="font-medium">{t.category ?? "-"}</div>
                                            <div className="truncate text-sm opacity-70">
                                                {formatDate(t.date, locale)}{t.description ? ` · ${t.description}` : ""}
                                            </div>
                                        </div>
                                        <div className="flex shrink-0 items-center gap-3">
                                            <span className={`tabular-nums font-semibold ${t.type === "income" ? "text-green-700 dark:text-green-400" : "text-red-700 dark:text-red-400"}`}>
                                                {t.type === "income" ? "+" : "−"} {formatMoney(t.amount, currency, locale)}
                                                <span className="sr-only">{t.type === "income" ? " gelir" : " gider"}</span>
                                            </span>
                                            <button className="text-sm text-blue-600 dark:text-blue-400" onClick={() => startEdit(t)}>Düzenle</button>
                                            <button className="text-sm text-red-600 dark:text-red-400" onClick={() => handleDelete(t.id)}>Sil</button>
                                        </div>
                                    </li>
                                ))}
                            </ul>
                            {list.data.meta.last_page > 1 && (
                                <nav aria-label="Sayfalama" className="mt-3 flex items-center justify-between text-sm">
                                    <button disabled={page <= 1} onClick={() => setPage((p) => p - 1)} className="rounded border px-3 py-1 disabled:opacity-40">Önceki</button>
                                    <span>Sayfa {list.data.meta.current_page} / {list.data.meta.last_page} · {list.data.meta.total} işlem</span>
                                    <button disabled={page >= list.data.meta.last_page} onClick={() => setPage((p) => p + 1)} className="rounded border px-3 py-1 disabled:opacity-40">Sonraki</button>
                                </nav>
                            )}
                        </>
                    )
                )}
            </section>

            <form onSubmit={handleSubmit} className="flex h-fit flex-col gap-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <h2 className="font-semibold">{editId ? "İşlemi düzenle" : "Yeni işlem"}</h2>
                <fieldset className="grid grid-cols-2 gap-2">
                    <legend className="sr-only">İşlem türü</legend>
                    {[{ v: "expense", l: "Gider" }, { v: "income", l: "Gelir" }].map((o) => (
                        <label key={o.v} className={`cursor-pointer rounded border p-2 text-center text-sm ${form.type === o.v ? "border-blue-600 bg-blue-50 font-semibold dark:bg-blue-950/40" : "dark:border-gray-600"}`}>
                            <input type="radio" name="type" value={o.v} checked={form.type === o.v} onChange={change} className="sr-only" />
                            {o.l}
                        </label>
                    ))}
                </fieldset>
                <label className="text-sm">Tutar ({currency})
                    <input name="amount" value={form.amount} onChange={change} type="number" min={0.01} step={0.01} required className={`${field} w-full text-lg`} />
                </label>
                <label className="text-sm">Kategori
                    <select name="category_id" value={form.category_id} onChange={change} required className={`${field} w-full`}>
                        <option value="">Kategori seç…</option>
                        {(categories.data ?? []).map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </select>
                </label>
                <label className="text-sm">Tarih
                    <input name="date" value={form.date} onChange={change} type="date" required className={`${field} w-full`} />
                </label>
                <label className="text-sm">Açıklama (isteğe bağlı)
                    <input name="description" value={form.description} onChange={change} maxLength={255} className={`${field} w-full`} />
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

export default Transactions;
