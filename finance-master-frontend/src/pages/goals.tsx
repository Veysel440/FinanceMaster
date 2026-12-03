import React, { useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "../api/axios";
import type { Goal } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { useAuth } from "../context/AuthContext";
import { useApi } from "../hooks/useApi";
import { formatDate, formatMoney, isoDate } from "../utils/format";

const emptyForm = { title: "", target_amount: "", current_amount: "", end_date: "" };
const field = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

const tomorrow = () => {
    const d = new Date();
    d.setDate(d.getDate() + 1);
    return isoDate(d);
};

const Goals = () => {
    const { user } = useAuth();
    const currency = user?.currency ?? "TRY";
    const locale = user?.locale ?? "tr";

    const [form, setForm] = useState(emptyForm);
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const goals = useApi(async () => unwrap<Goal[]>(await api.get("/goals")));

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
            await goals.reload();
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
            await goals.reload();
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
        <div className="mx-auto grid max-w-5xl gap-6 p-4 lg:grid-cols-[1fr_320px]">
            <section>
                <h1 className="mb-3 text-2xl font-bold">Hedefler</h1>
                {goals.loading && <LoadingState />}
                {goals.error && <ErrorState message={goals.error} onRetry={goals.reload} />}
                {goals.data && !goals.loading && (
                    goals.data.length === 0 ? (
                        <EmptyState title="Henüz hedef yok" hint="Biriktirmek istediğin bir tutar ve tarih belirle." />
                    ) : (
                        <ul className="grid gap-3 sm:grid-cols-2">
                            {goals.data.map((g) => {
                                const pct = Math.min(Math.max(Number(g.progress) || 0, 0), 100);
                                return (
                                    <li key={g.id} className="rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                                        <div className="flex items-start justify-between gap-2">
                                            <h2 className="font-semibold">{g.title}</h2>
                                            {g.status === "completed" && (
                                                <span className="rounded bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900/40 dark:text-green-300">
                                                    Tamamlandı
                                                </span>
                                            )}
                                        </div>
                                        <div
                                            className="mt-3 h-2 overflow-hidden rounded bg-gray-200 dark:bg-gray-700"
                                            role="progressbar"
                                            aria-valuemin={0}
                                            aria-valuemax={100}
                                            aria-valuenow={Math.round(pct)}
                                            aria-label="Hedef ilerlemesi"
                                        >
                                            <div className="h-full bg-blue-600" style={{ width: `${pct}%` }} />
                                        </div>
                                        <p className="mt-1 text-sm tabular-nums">
                                            {formatMoney(g.current_amount, currency, locale)} / {formatMoney(g.target_amount, currency, locale)}
                                            <span className="opacity-70"> · %{Math.round(pct)}</span>
                                        </p>
                                        <p className="text-sm opacity-70">Son tarih: {formatDate(g.end_date, locale)}</p>
                                        <div className="mt-2 flex gap-3 text-sm">
                                            <button className="text-blue-600 dark:text-blue-400" onClick={() => startEdit(g)}>Düzenle</button>
                                            <button className="text-red-600 dark:text-red-400" onClick={() => handleDelete(g.id)}>Sil</button>
                                        </div>
                                    </li>
                                );
                            })}
                        </ul>
                    )
                )}
            </section>

            <form onSubmit={handleSubmit} className="flex h-fit flex-col gap-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <h2 className="font-semibold">{editId ? "Hedefi düzenle" : "Yeni hedef"}</h2>
                <label className="text-sm">Başlık
                    <input name="title" value={form.title} onChange={change} maxLength={255} required className={field} />
                </label>
                <label className="text-sm">Hedef tutar ({currency})
                    <input name="target_amount" type="number" min={0.01} step={0.01} value={form.target_amount} onChange={change} required className={field} />
                </label>
                <label className="text-sm">Biriken tutar
                    <input name="current_amount" type="number" min={0} step={0.01} value={form.current_amount} onChange={change} className={field} />
                </label>
                <label className="text-sm">Son tarih
                    <input name="end_date" type="date" min={tomorrow()} value={form.end_date} onChange={change} required className={field} />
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

export default Goals;
