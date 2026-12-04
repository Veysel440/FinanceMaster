import React, { useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "../api/axios";
import type { Category } from "../api/types";
import { EmptyState, ErrorState, LoadingState } from "../components/StateViews";
import { useApi } from "../hooks/useApi";

const Categories = () => {
    const [name, setName] = useState("");
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const categories = useApi(async () => unwrap<Category[]>(await api.get("/categories")));

    const reset = () => { setName(""); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!name.trim()) return;
        setSaving(true);
        try {
            if (editId) {
                await api.put(`/categories/${editId}`, { name: name.trim() });
                toast.success("Kategori güncellendi.");
            } else {
                await api.post("/categories", { name: name.trim() });
                toast.success("Kategori eklendi.");
            }
            reset();
            await categories.reload();
        } catch (err) {
            toast.error(errorMessage(err, editId ? "Kategori güncellenemedi." : "Kategori eklenemedi."));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm("Bu kategoriyi silmek istediğine emin misin?")) return;
        try {
            await api.delete(`/categories/${id}`);
            toast.success("Kategori silindi.");
            await categories.reload();
        } catch (err) {
            toast.error(errorMessage(err, "Kategori silinemedi."));
        }
    };

    return (
        <div className="mx-auto max-w-2xl space-y-4 p-4">
            <h1 className="text-2xl font-bold">Kategoriler</h1>

            <form onSubmit={handleSubmit} className="flex gap-2 rounded-lg bg-white p-3 shadow-sm dark:bg-gray-800">
                <label className="sr-only" htmlFor="category-name">Kategori adı</label>
                <input
                    id="category-name"
                    value={name}
                    onChange={(e) => setName(e.target.value)}
                    placeholder={editId ? "Yeni ad" : "Yeni kategori adı"}
                    maxLength={255}
                    required
                    className="flex-1 rounded border p-2 dark:border-gray-600 dark:bg-gray-900"
                />
                <button type="submit" disabled={saving} className="rounded bg-blue-600 px-4 text-white disabled:opacity-60">
                    {editId ? "Güncelle" : "Ekle"}
                </button>
                {editId && <button type="button" onClick={reset} className="rounded border px-3 dark:border-gray-600">İptal</button>}
            </form>

            {categories.loading && <LoadingState />}
            {categories.error && <ErrorState message={categories.error} onRetry={categories.reload} />}
            {categories.data && !categories.loading && (
                categories.data.length === 0 ? (
                    <EmptyState title="Kategori yok" hint="Yukarıdan ilk kategorini ekle." />
                ) : (
                    <ul className="divide-y rounded-lg bg-white shadow-sm dark:divide-gray-700 dark:bg-gray-800">
                        {categories.data.map((c) => (
                            <li key={c.id} className="flex items-center justify-between p-3">
                                <span>
                                    {c.name}
                                    {c.is_default && (
                                        <span className="ml-2 rounded bg-gray-100 px-2 py-0.5 text-xs opacity-80 dark:bg-gray-700">Varsayılan</span>
                                    )}
                                </span>
                                {!c.is_default && (
                                    <div className="flex gap-3 text-sm">
                                        <button className="text-blue-600 dark:text-blue-400" onClick={() => { setName(c.name); setEditId(c.id); }}>Düzenle</button>
                                        <button className="text-red-600 dark:text-red-400" onClick={() => handleDelete(c.id)}>Sil</button>
                                    </div>
                                )}
                            </li>
                        ))}
                    </ul>
                )
            )}
        </div>
    );
};

export default Categories;
