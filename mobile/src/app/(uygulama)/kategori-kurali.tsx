import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, CategoryRule, Project } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Loaded, Notice, Select, Text, Toggle } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";
import { MATCH_TYPES } from "@/utils/rules";

/** Listede "hepsi" ya da "yok" seçeneğinin değeri. */
const NONE = 0;

type Start = { accounts: Account[]; categories: Category[]; projects: Project[]; rule: CategoryRule | null };

/** Yeni kategori kuralı ya da `id` verilirse var olanın düzeltilmesi. */
export default function CategoryRuleScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("rules.form");
    const form = useFormData<Start>(["category-rule", id ?? "new"], async (signal) => {
        const [accounts, categories, projects, rule] = await Promise.all([
            getData<Account[]>("/accounts", undefined, signal),
            getData<Category[]>("/categories", undefined, signal),
            getData<Project[]>("/projects", undefined, signal),
            id ? getData<CategoryRule>(`/transaction-rules/${encodeURIComponent(id)}`, undefined, signal) : null,
        ]);
        return { accounts, categories, projects, rule };
    });
    return (
        <FormScreen title={t(id ? "editTitle" : "createTitle")}>
            <Loaded query={form}>{(data) => <RuleForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function RuleForm({ accounts, categories, projects, rule }: Start) {
    const t = useTranslations("rules");
    const tWeb = useTranslations("web.rules");
    const tProjects = useTranslations("projects");
    const tForm = useTranslations("mobile.form");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(rule?.name ?? "");
    const [matchType, setMatchType] = useState(rule?.match_type ?? "contains");
    const [pattern, setPattern] = useState(rule?.pattern ?? "");
    const [categoryId, setCategoryId] = useState<number | null>(rule?.category_id ?? null);
    const [projectId, setProjectId] = useState(rule?.project_id ?? NONE);
    const [renameTo, setRenameTo] = useState(rule?.rename_to ?? "");
    const [type, setType] = useState<"any" | "income" | "expense">(rule?.type ?? "any");
    const [accountId, setAccountId] = useState(rule?.account_id ?? NONE);
    const [min, setMin] = useState(amountText(rule?.amount_min, locale));
    const [max, setMax] = useState(amountText(rule?.amount_max, locale));
    const [priority, setPriority] = useState(String(rule?.priority ?? 100));
    const [active, setActive] = useState(rule?.is_active ?? true);
    const [narrow, setNarrow] = useState(rule !== null && (rule.type !== null || rule.account_id !== null || rule.currency !== null));
    // Kuralın hesabı arşivlenmişse listede yoktur; adı kuraldan gelir.
    const kept = rule !== null && rule.account_id !== null && !accounts.some((a) => a.id === rule.account_id) ? [{ value: rule.account_id, label: rule.account ?? "—" }] : [];
    const currency = accounts.find((a) => a.id === accountId)?.currency ?? rule?.currency ?? user?.currency ?? "TRY";

    const submit = () => {
        if (name.trim() === "") return setError(tForm("titleRequired"));
        if (pattern.trim() === "") return setError(tForm("patternRequired"));
        if (categoryId === null) return setError(tForm("categoryRequired"));
        const body = {
            name: name.trim(),
            match_type: matchType,
            pattern: pattern.trim(),
            category_id: categoryId,
            project_id: projectId || null,
            rename_to: renameTo.trim() || null,
            type: type === "any" ? null : type,
            // Değişmeyen hesap gönderilmez: arşivlenmiş olabilir.
            account_id: accountId === (rule?.account_id ?? NONE) ? undefined : accountId || null,
            amount_min: normalizeAmountInput(min) || null,
            amount_max: normalizeAmountInput(max) || null,
            priority: priority.trim() || 100,
            is_active: active,
        };
        void save(
            rule
                ? { name: "save", send: () => request("PUT", `/transaction-rules/${rule.id}`, { body }), done: t("toast.updated"), failed: t("toast.saveFailed") }
                : { name: "save", send: () => request("POST", "/transaction-rules", { body }), done: t("toast.created"), failed: t("toast.saveFailed") },
        );
    };
    const remove = async () => {
        if (rule === null || !(await confirm(t("toast.confirmDelete", { name: rule.name }), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/transaction-rules/${rule.id}`), done: t("toast.deleted"), failed: t("toast.saveFailed") });
    };

    return (
        <>
            <Field label={t("form.name")} value={name} onChangeText={setName} placeholder={t("form.namePlaceholder")} maxLength={100} />
            <Select label={t("form.matchType")} options={MATCH_TYPES.map((value) => ({ value, label: t(`sentence.${value}`) }))} value={matchType} onChange={setMatchType} />
            <Field label={t("form.pattern")} hint={t("form.patternHint")} value={pattern} onChangeText={setPattern} placeholder={t("form.patternPlaceholder")} maxLength={100} autoCorrect={false} />
            <Select label={t("form.category")} placeholder={t("form.categoryPlaceholder")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setCategoryId} />
            {projects.length > 0 && (
                <View style={{ gap: 6 }}>
                    <Select
                        label={tProjects("transaction.label")}
                        options={[{ value: NONE, label: tProjects("transaction.none") }, ...projects.map((p) => ({ value: p.id, label: p.name, detail: p.status === "finished" ? tProjects("finished") : undefined }))]}
                        value={projectId}
                        onChange={setProjectId}
                    />
                    <Text size="small" tone="ink3">{tProjects("auto.ruleHint")}</Text>
                </View>
            )}
            <Field label={`${t("form.renameTo")} ${t("form.optional")}`} value={renameTo} onChangeText={setRenameTo} placeholder={t("form.renamePlaceholder")} maxLength={200} />
            <LinkButton label={t("form.narrow")} expanded={narrow} onPress={() => setNarrow(!narrow)} />
            {narrow && (
                <>
                    <Select label={t("form.type")} options={[{ value: "any", label: t("form.anyType") }, { value: "expense", label: t("sentence.expense") }, { value: "income", label: t("sentence.income") }]} value={type} onChange={setType} />
                    <Select label={t("form.account")} options={[{ value: NONE, label: t("form.anyAccount") }, ...kept, ...accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))]} value={accountId} onChange={setAccountId} />
                    <View style={{ flexDirection: "row", gap: 12 }}>
                        <View style={{ flex: 1 }}><Field label={t("form.amountMin", { currency })} value={min} onChangeText={setMin} keyboardType="decimal-pad" /></View>
                        <View style={{ flex: 1 }}><Field label={t("form.amountMax", { currency })} value={max} onChangeText={setMax} keyboardType="decimal-pad" /></View>
                    </View>
                    <Field label={t("form.priority")} hint={t("form.priorityHint")} value={priority} onChangeText={setPriority} keyboardType="number-pad" maxLength={4} />
                </>
            )}
            <Toggle label={tWeb("activeLabel")} value={active} onChange={setActive} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : t(rule ? "form.save" : "form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {rule && <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
