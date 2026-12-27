"use client";

import React, { useEffect, useRef, useState } from "react";
import { Sparkles } from "lucide-react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, idempotent, newIdempotencyKey, unwrap } from "@/api/axios";
import type { Account, Category, CategorySuggestion, Transaction } from "@/api/types";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { useApi, useInvalidate } from "@/hooks/useApi";
import { useDebouncedValue } from "@/hooks/useDebouncedValue";
import { isoDate } from "@/utils/format";
import { AMOUNT_PATTERN, normalizeAmountInput } from "@/utils/amountInput";

type Props = {
    /** Düzenlenen kayıt; yoksa yeni kayıt fişi. Değişince bileşen `key` ile yeniden kurulmalı. */
    editing?: Transaction | null;
    /** Yeni kayıtta önerilen hesap (ör. hesap filtresi açıkken o hesap). */
    preferredAccountId?: number | null;
    /** Kayıt başarıyla yazıldıktan sonra. */
    onDone?: (saved: "created" | "updated") => void;
    onCancel?: () => void;
    autoFocus?: boolean;
    /** Tutar alanına dışarıdan odaklanmak için. */
    amountRef?: React.Ref<HTMLInputElement>;
    idPrefix?: string;
};

/**
 * Gelir/gider fişi. İşlemler sayfasının yan sütununda ve her sayfadan açılan
 * hızlı kayıt panelinde aynı form kullanılır. Yeni kayıtlar tekrar anahtarıyla
 * gönderilir: ağ hatasından sonra yeniden denenen gönderim ikinci kayıt açmaz.
 */
export default function TransactionForm({ editing, preferredAccountId, onDone, onCancel, autoFocus, amountRef, idPrefix = "fis" }: Props) {
    const t = useTranslations("transactions");
    const { user } = useAuth();
    const invalidate = useInvalidate();
    const currency = user?.currency ?? "TRY";

    const [form, setForm] = useState(() => ({
        account_id: editing ? String(editing.account_id) : "",
        category_id: editing ? String(editing.category_id) : "",
        type: editing?.type ?? "expense",
        amount: editing ? String(editing.amount) : "",
        date: editing ? editing.date.slice(0, 10) : isoDate(new Date()),
        description: editing?.description ?? "",
    }));
    const [saving, setSaving] = useState(false);
    const submitKey = useRef(newIdempotencyKey());
    // Kategoriyi kim seçti: kullanıcı seçtiyse öneri onu değiştirmez, yalnızca yanında gösterilir.
    const [categorySource, setCategorySourceState] = useState<"user" | "suggested" | null>(editing ? "user" : null);
    const sourceRef = useRef(categorySource);
    const setCategorySource = (v: typeof categorySource) => {
        sourceRef.current = v;
        setCategorySourceState(v);
    };
    const [suggestion, setSuggestion] = useState<{ text: string; id: number | null } | null>(null);

    const categories = useApi(["categories"], async () => unwrap<Category[]>(await api.get("/categories")));
    const accounts = useApi(["ledger", "accounts"], async () => unwrap<Account[]>(await api.get("/accounts")));

    const accountList = accounts.data ?? [];
    const preferred = accountList.find((a) => a.id === preferredAccountId);
    // Fişte hesap seçilmediyse önerilen ya da ilk hesap kullanılır.
    const formAccountId = form.account_id || String(preferred?.id ?? accountList[0]?.id ?? "");
    const formCurrency = accountList.find((a) => String(a.id) === formAccountId)?.currency ?? currency;

    const change = (e: React.ChangeEvent<HTMLInputElement | HTMLSelectElement>) => {
        setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
        // Açıklama silinince önerilen kategori de kalkar.
        if (e.target.name === "description" && e.target.value.trim().length < 3 && sourceRef.current === "suggested") {
            setForm((f) => ({ ...f, category_id: "" }));
            setCategorySource(null);
        }
    };

    const categoryList = categories.data ?? [];
    const categoryName = (id: number | null) => categoryList.find((c) => c.id === id)?.name;

    // Açıklama yazılırken geçmiş kayıtlardan kategori önerisi. Kullanıcı kategori
    // seçmediyse öneri doğrudan uygulanır; öneri kalkarsa önerilen seçim de kalkar.
    const description = useDebouncedValue(form.description.trim(), 350);
    useEffect(() => {
        if (description.length < 3) return;
        let active = true;
        api.get("/categories/suggest", { params: { description, type: form.type } })
            .then((res) => {
                if (!active) return;
                const id = unwrap<CategorySuggestion>(res).category_id;
                setSuggestion({ text: description, id });
                if (sourceRef.current === "user") return;
                if (id !== null) {
                    setForm((f) => ({ ...f, category_id: String(id) }));
                    setCategorySource("suggested");
                } else if (sourceRef.current === "suggested") {
                    setForm((f) => ({ ...f, category_id: "" }));
                    setCategorySource(null);
                }
            })
            .catch(() => undefined);
        return () => {
            active = false;
        };
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [description, form.type]);
    const suggested = suggestion && suggestion.text === description && description.length >= 3 ? suggestion.id : null;

    const changeCategory = (e: React.ChangeEvent<HTMLSelectElement>) => {
        change(e);
        setCategorySource(e.target.value ? "user" : null);
    };
    const otherSuggestion = categorySource === "user" && suggested !== null && String(suggested) !== form.category_id ? categoryName(suggested) : undefined;

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        // Tutar metin olarak gider: "0.1" kayan noktaya çevrilip bozulmaz.
        const payload = {
            ...form,
            amount: normalizeAmountInput(form.amount),
            category_id: Number(form.category_id),
            account_id: formAccountId ? Number(formAccountId) : undefined,
            description: form.description.trim() || null,
        };
        try {
            if (editing) {
                await api.put(`/transactions/${editing.id}`, payload);
                toast.success(t("toast.updated"));
            } else {
                await api.post("/transactions", payload, idempotent(submitKey.current));
                submitKey.current = newIdempotencyKey();
                toast.success(t("toast.added"));
                // Aynı fişle arka arkaya kayıt: tür, hesap ve tarih korunur.
                setForm((f) => ({ ...f, amount: "", description: "" }));
            }
            await invalidate("ledger");
            onDone?.(editing ? "updated" : "created");
        } catch (err) {
            toast.error(errorMessage(err, editing ? t("toast.updateFailed") : t("toast.addFailed")));
        } finally {
            setSaving(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="space-y-4" aria-label={editing ? t("form.editTitle") : t("form.title")}>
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
                    id={`${idPrefix}-tutar`}
                    name="amount"
                    value={form.amount}
                    onChange={change}
                    type="text"
                    inputMode="decimal"
                    pattern={AMOUNT_PATTERN}
                    autoComplete="off"
                    autoFocus={autoFocus}
                    required
                    placeholder={t("form.amountPlaceholder")}
                    className={`${fieldClass} figures font-serif text-2xl font-semibold`}
                />
            </label>
            <label className={labelClass}>{t("form.description")} <span className="font-normal text-ink-3">{t("form.optional")}</span>
                <input name="description" value={form.description} onChange={change} maxLength={255} placeholder={t("form.descriptionPlaceholder")} className={fieldClass} />
            </label>
            <div>
                <label className={labelClass}>{t("form.category")}
                    <select
                        name="category_id"
                        value={form.category_id}
                        onChange={changeCategory}
                        required
                        aria-describedby={categorySource === "suggested" || otherSuggestion ? `${idPrefix}-kategori-oneri` : undefined}
                        className={fieldClass}
                    >
                        <option value="">{t("form.categoryPlaceholder")}</option>
                        {categoryList.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                    </select>
                </label>
                {categorySource === "suggested" && (
                    <p id={`${idPrefix}-kategori-oneri`} className="mt-1 inline-flex items-center gap-1 text-xs text-ink-3">
                        <Sparkles size={12} aria-hidden className="text-accent" /> {t("form.suggested")}
                    </p>
                )}
                {otherSuggestion && (
                    <button
                        type="button"
                        id={`${idPrefix}-kategori-oneri`}
                        onClick={() => {
                            setForm((f) => ({ ...f, category_id: String(suggested) }));
                            setCategorySource("suggested");
                        }}
                        aria-label={t("form.useSuggestion", { name: otherSuggestion })}
                        className="mt-1 inline-flex items-center gap-1 text-xs text-ink-2 underline decoration-rule-strong hover:text-ink"
                    >
                        <Sparkles size={12} aria-hidden className="text-accent" /> {t("form.suggestion", { name: otherSuggestion })}
                    </button>
                )}
            </div>
            <label className={labelClass}>{t("form.date")}
                <input name="date" value={form.date} onChange={change} type="date" required className={fieldClass} />
            </label>
            <div className="flex gap-2 pt-1">
                <Button type="submit" disabled={saving} className="flex-1">
                    {saving ? t("form.saving") : editing ? t("form.update") : t("form.submit")}
                </Button>
                {onCancel && <Button type="button" variant="quiet" onClick={onCancel}>{t("form.cancel")}</Button>}
            </div>
        </form>
    );
}
