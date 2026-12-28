import { useQuery } from "@tanstack/react-query";
import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, CategorySuggestion, Project, Transaction } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { FONTS } from "@/theme";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";
import { useDebounced } from "@/utils/useDebounced";

/** Listede "yok" seçeneğinin değeri. */
const NONE = 0;

/** Kayıt fişi: yeni gelir/gider ya da `id` verilirse var olan kaydın düzeltilmesi. `project`, seçili gelen projedir. */
export default function EntryScreen() {
    const { id, project } = useLocalSearchParams<{ id?: string; project?: string }>();
    const t = useTranslations("transactions");
    const form = useFormData(["entry", id ?? "new"], async (signal) => {
        const [accounts, categories, projects, entry] = await Promise.all([
            getData<Account[]>("/accounts", undefined, signal),
            getData<Category[]>("/categories", undefined, signal),
            getData<Project[]>("/projects", undefined, signal),
            id ? getData<Transaction>(`/transactions/${encodeURIComponent(id)}`, undefined, signal) : null,
        ]);
        return { accounts, categories, projects, entry };
    });

    return (
        <FormScreen title={id ? t("form.editTitle") : t("panel.title")}>
            <Loaded query={form}>{(data) => <EntryForm key={data.entry?.id ?? "new"} {...data} startProject={Number(project) || NONE} />}</Loaded>
        </FormScreen>
    );
}

function EntryForm({ accounts, categories, projects, entry, startProject }: { accounts: Account[]; categories: Category[]; projects: Project[]; entry: Transaction | null; startProject: number }) {
    const t = useTranslations("transactions");
    const tMobile = useTranslations("mobile");
    const tProjects = useTranslations("projects");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();

    const [type, setType] = useState<"income" | "expense">(entry?.type === "income" ? "income" : "expense");
    const [amount, setAmount] = useState(amountText(entry?.amount, locale));
    const [description, setDescription] = useState(entry?.description ?? "");
    const [day, setDay] = useState(entry?.date.slice(0, 10) ?? isoDate(new Date()));
    const [accountId, setAccountId] = useState<number | null>(entry?.account_id ?? accounts[0]?.id ?? null);
    // Kullanıcının kendi seçtiği kategori; yoksa öneri kullanılır.
    const [chosen, setChosen] = useState<number | null>(entry?.category_id ?? null);
    const [projectId, setProjectId] = useState(entry === null ? startProject : (entry.project_id ?? NONE));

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

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        if (categoryId === null) return setError(tMobile("form.categoryRequired"));
        // Tutar metin olarak gider; kayan noktaya çevrilmez. Değişmeyen hesap gönderilmez: arşivlenmiş olabilir.
        const body = { type, amount: normalizeAmountInput(amount), date: day, description: typed || null, category_id: categoryId, account_id: accountId === entry?.account_id ? undefined : (accountId ?? undefined), project_id: projectId || null };
        void save(
            entry
                ? { name: "save", send: () => request("PUT", `/transactions/${entry.id}`, { body }), done: t("toast.updated"), failed: t("toast.updateFailed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/transactions", { body, idempotencyKey }), done: t("toast.added"), failed: t("toast.addFailed") },
        );
    };

    const remove = async () => {
        if (entry === null || !(await confirm(t("toast.confirmDelete"), { yes: t("ledger.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/transactions/${entry.id}`), done: t("toast.deleted"), failed: t("toast.deleteFailed") });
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
            {projects.length > 0 && (
                <Select
                    label={tProjects("transaction.label")}
                    options={[{ value: NONE, label: tProjects("transaction.none") }, ...projects.map((p) => ({ value: p.id, label: p.name, detail: p.status === "finished" ? tProjects("finished") : undefined }))]}
                    value={projectId}
                    onChange={setProjectId}
                />
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : entry ? t("form.update") : t("form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {entry && <Button variant="danger" label={t("ledger.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
