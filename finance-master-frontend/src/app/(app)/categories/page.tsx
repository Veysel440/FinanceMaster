"use client";

import React, { useState } from "react";
import { Lock, Pencil, Trash2 } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import type { Category } from "@/api/types";
import { EmptyState, ErrorState, LoadingState } from "@/components/StateViews";
import { Button, PageHeader, fieldClass } from "@/components/ui";
import { useApi, useInvalidate } from "@/hooks/useApi";

const Categories = () => {
    const t = useTranslations("categories");
    const [name, setName] = useState("");
    const [editId, setEditId] = useState<number | null>(null);
    const [saving, setSaving] = useState(false);

    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const invalidate = useInvalidate();

    const reset = () => { setName(""); setEditId(null); };

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!name.trim()) return;
        setSaving(true);
        try {
            if (editId) {
                await api.put(`/categories/${editId}`, { name: name.trim() });
                toast.success(t("toast.updated"));
            } else {
                await api.post("/categories", { name: name.trim() });
                toast.success(t("toast.created"));
            }
            reset();
            await invalidate("categories", "ledger");
        } catch (err) {
            toast.error(errorMessage(err, editId ? t("toast.updateFailed") : t("toast.createFailed")));
        } finally {
            setSaving(false);
        }
    };

    const handleDelete = async (id: number) => {
        if (!window.confirm(t("toast.deleteConfirm"))) return;
        try {
            await api.delete(`/categories/${id}`);
            toast.success(t("toast.deleted"));
            if (editId === id) reset();
            await invalidate("categories", "ledger");
        } catch (err) {
            toast.error(errorMessage(err, t("toast.deleteFailed")));
        }
    };

    const own = (categories.data ?? []).filter((c) => !c.is_default);
    const defaults = (categories.data ?? []).filter((c) => c.is_default);

    return (
        <div className="settle max-w-3xl">
            <PageHeader title={t("header.title")} note={t("header.note")} />

            <form onSubmit={handleSubmit} className="mb-8 flex flex-wrap items-end gap-2">
                <label className="min-w-[14rem] flex-1 text-sm font-medium text-ink-2" htmlFor="category-name">
                    {editId ? t("form.renameLabel") : t("form.newLabel")}
                    <input
                        id="category-name"
                        value={name}
                        onChange={(e) => setName(e.target.value)}
                        placeholder={t("form.placeholder")}
                        maxLength={255}
                        required
                        className={fieldClass}
                    />
                </label>
                <Button type="submit" disabled={saving}>{saving ? t("form.saving") : editId ? t("form.update") : t("form.add")}</Button>
                {editId && <Button type="button" variant="quiet" onClick={reset}>{t("form.cancel")}</Button>}
            </form>

            {categories.loading && <LoadingState rows={6} />}
            {categories.error && <ErrorState message={categories.error} onRetry={categories.reload} />}
            {categories.data && !categories.loading && (
                categories.data.length === 0 ? (
                    <EmptyState title={t("list.emptyTitle")} hint={t("list.emptyHint")} />
                ) : (
                    <div className="grid gap-8 sm:grid-cols-2">
                        <section aria-labelledby="kendi">
                            <h2 id="kendi" className="mb-1 border-b border-ink pb-1.5 font-serif text-lg font-semibold">{t("list.ownTitle")}</h2>
                            {own.length === 0 ? (
                                <p className="py-3 text-sm text-ink-2">{t("list.ownEmpty")}</p>
                            ) : (
                                <ul>
                                    {own.map((c) => (
                                        <li key={c.id} className={`flex items-center justify-between border-b border-rule py-2 ${editId === c.id ? "bg-accent-wash/60" : ""}`}>
                                            <span className="text-ink">{c.name}</span>
                                            <span className="flex gap-0.5">
                                                <button
                                                    className="rounded-[3px] p-1.5 text-ink-3 hover:bg-paper-2 hover:text-ink"
                                                    onClick={() => { setName(c.name); setEditId(c.id); }}
                                                    title={t("list.edit")}
                                                >
                                                    <Pencil size={15} aria-hidden /><span className="sr-only">{t("list.editSr", { name: c.name })}</span>
                                                </button>
                                                <button className="rounded-[3px] p-1.5 text-ink-3 hover:bg-danger-wash hover:text-danger" onClick={() => handleDelete(c.id)} title={t("list.delete")}>
                                                    <Trash2 size={15} aria-hidden /><span className="sr-only">{t("list.deleteSr", { name: c.name })}</span>
                                                </button>
                                            </span>
                                        </li>
                                    ))}
                                </ul>
                            )}
                        </section>
                        <section aria-labelledby="hazir">
                            <h2 id="hazir" className="mb-1 border-b border-ink pb-1.5 font-serif text-lg font-semibold">{t("list.defaultsTitle")}</h2>
                            <ul>
                                {defaults.map((c) => (
                                    <li key={c.id} className="flex items-center justify-between border-b border-rule py-2 text-ink-2">
                                        {c.name}
                                        <Lock size={14} className="text-ink-3" aria-label={t("list.locked")} />
                                    </li>
                                ))}
                            </ul>
                        </section>
                    </div>
                )
            )}
        </div>
    );
};

export default Categories;
