import { useQuery, useQueryClient } from "@tanstack/react-query";
import { randomUUID } from "expo-crypto";
import { router, useLocalSearchParams } from "expo-router";
import { X } from "@/ui/icons";
import React, { useRef, useState } from "react";
import { AccessibilityInfo, KeyboardAvoidingView, Platform, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { ApiError, getData, request } from "@/api/client";
import type { Account, Category, CategorySuggestion, Transaction } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { FONTS, useColors } from "@/theme";
import { Button, Field, IconButton, Loading, LoadFailed, Notice, Segments, Select, Text, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { isoDate } from "@/utils/format";
import { useDebounced } from "@/utils/useDebounced";

/** Kayıt fişi: yeni gelir/gider ya da `id` verilirse var olan kaydın düzeltilmesi. */
export default function EntryScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("transactions");
    const tNav = useTranslations("common.nav");
    const colors = useColors();
    const insets = useSafeAreaInsets();

    const { data, isPending, isError, refetch } = useQuery({
        queryKey: ["ledger", "entry-form", id ?? "new"],
        queryFn: async ({ signal }) => {
            const [accounts, categories, entry] = await Promise.all([
                getData<Account[]>("/accounts", undefined, signal),
                getData<Category[]>("/categories", undefined, signal),
                id ? getData<Transaction>(`/transactions/${encodeURIComponent(id)}`, undefined, signal) : null,
            ]);
            return { accounts, categories, entry };
        },
    });

    return (
        <KeyboardAvoidingView behavior={Platform.OS === "ios" ? "padding" : "height"} style={{ flex: 1, backgroundColor: colors.paper }}>
            <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", paddingTop: Platform.OS === "ios" ? 8 : insets.top + 4, paddingLeft: 20, paddingRight: 6, borderBottomWidth: 1, borderColor: colors.ink }}>
                <Text size="title" font="serif" accessibilityRole="header">{id ? t("form.editTitle") : t("panel.title")}</Text>
                <IconButton label={tNav("close")} onPress={() => router.back()}><X size={22} color={colors.ink} /></IconButton>
            </View>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 20, paddingBottom: insets.bottom + 24, gap: 18, width: "100%", maxWidth: 520, alignSelf: "center" }}>
                {isPending && <Loading />}
                {isError && !data && <LoadFailed onRetry={() => void refetch()} />}
                {data && <EntryForm key={data.entry?.id ?? "new"} {...data} />}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}

function EntryForm({ accounts, categories, entry }: { accounts: Account[]; categories: Category[]; entry: Transaction | null }) {
    const t = useTranslations("transactions");
    const tMobile = useTranslations("mobile");
    const client = useQueryClient();
    const { user } = useAuth();
    const { locale } = usePreferences();
    const errorText = useErrorText();

    const [type, setType] = useState<"income" | "expense">(entry?.type === "income" ? "income" : "expense");
    const [amount, setAmount] = useState((entry?.amount ?? "").replace(".", locale === "tr" ? "," : "."));
    const [description, setDescription] = useState(entry?.description ?? "");
    const [day, setDay] = useState(entry?.date.slice(0, 10) ?? isoDate(new Date()));
    const [accountId, setAccountId] = useState<number | null>(entry?.account_id ?? accounts[0]?.id ?? null);
    // Kullanıcının kendi seçtiği kategori; yoksa öneri kullanılır.
    const [chosen, setChosen] = useState<number | null>(entry?.category_id ?? null);
    const [busy, setBusy] = useState<"save" | "delete" | null>(null);
    const [error, setError] = useState<string | null>(null);
    // Aynı gönderim ağ hatasından sonra yinelenirse sunucu ikinci kayıt açmaz (ADR 0004).
    const submitKey = useRef(randomUUID());

    const typed = description.trim();
    const settled = useDebounced(typed);
    const suggestion = useQuery({
        queryKey: ["suggest", type, settled],
        queryFn: ({ signal }) => getData<CategorySuggestion>("/categories/suggest", { description: settled, type }, signal),
        enabled: chosen === null && settled.length >= 3,
    });
    const suggested = chosen === null && settled === typed && settled.length >= 3 ? (suggestion.data?.category_id ?? null) : null;
    const categoryId = chosen ?? suggested;
    const currency = accounts.find((a) => a.id === accountId)?.currency ?? entry?.currency ?? user?.currency ?? "TRY";

    const run = async (kind: "save" | "delete", action: () => Promise<unknown>, done: string, failed: string) => {
        setBusy(kind);
        setError(null);
        try {
            await action();
            AccessibilityInfo.announceForAccessibility(done);
            void client.invalidateQueries({ queryKey: ["ledger"] });
            router.back();
        } catch (e) {
            setBusy(null);
            if (e instanceof ApiError && e.code === "idempotency_key_reused") {
                // İlk gönderim kaydedilmiş, yanıtı telefona ulaşmamış; sonra fiş değiştirilmiş.
                submitKey.current = randomUUID();
                void client.invalidateQueries({ queryKey: ["ledger"], refetchType: "none" });
                setError(tMobile("error.previousSaved"));
            } else {
                setError(errorText(e, failed));
            }
        }
    };

    const save = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        if (categoryId === null) return setError(tMobile("form.categoryRequired"));
        // Tutar metin olarak gider; kayan noktaya çevrilmez. Değişmeyen hesap gönderilmez: arşivlenmiş olabilir.
        const body = { type, amount: normalizeAmountInput(amount), date: day, description: typed || null, category_id: categoryId, account_id: accountId === entry?.account_id ? undefined : (accountId ?? undefined) };
        return entry
            ? run("save", () => request("PUT", `/transactions/${entry.id}`, { body }), t("toast.updated"), t("toast.updateFailed"))
            : run("save", () => request("POST", "/transactions", { body, idempotencyKey: submitKey.current }), t("toast.added"), t("toast.addFailed"));
    };

    const remove = async () => {
        if (entry === null || !(await confirm(t("toast.confirmDelete"), { yes: t("ledger.delete"), no: t("form.cancel") }))) return;
        await run("delete", () => request("DELETE", `/transactions/${entry.id}`), t("toast.deleted"), t("toast.deleteFailed"));
    };

    return (
        <>
            <Segments label={t("form.typeLegend")} value={type} onChange={setType} options={[{ value: "expense", label: t("form.expense") }, { value: "income", label: t("form.income") }]} />
            <Field label={t("form.amount", { currency })} value={amount} onChangeText={setAmount} placeholder={t("form.amountPlaceholder")} keyboardType="decimal-pad" autoFocus={entry === null} style={{ fontFamily: FONTS.serif, fontSize: 28, minHeight: 60 }} />
            <Field label={`${t("form.description")} ${t("form.optional")}`} value={description} onChangeText={setDescription} placeholder={t("form.descriptionPlaceholder")} maxLength={255} />
            <View style={{ gap: 6 }}>
                <Select label={t("form.category")} placeholder={t("form.categoryPlaceholder")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setChosen} />
                {suggested !== null && <Text size="small" tone="ink3" accessibilityLiveRegion="polite">{t("form.suggested")}</Text>}
            </View>
            {accounts.length > 1 && <Select label={t("form.account")} options={accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={accountId} onChange={setAccountId} />}
            <DateField label={t("form.date")} value={day} onChange={setDay} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : entry ? t("form.update") : t("form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={() => void save()} />
            {entry && <Button variant="danger" label={t("ledger.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
