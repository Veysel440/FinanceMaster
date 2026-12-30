import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, Project, RecurringRule, RecurringSuggestion } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text, Toggle } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";

/** Listede "proje yok" seçeneğinin değeri. */
const NONE = 0;

type Start = { accounts: Account[]; categories: Category[]; projects: Project[]; rule: RecurringRule | null; suggestion: RecurringSuggestion | null };

/** Yeni düzenli işlem; `id` ile var olan kural, `suggestion` ile öneriden doldurulmuş form. */
export default function RuleScreen() {
    const { id, suggestion: key } = useLocalSearchParams<{ id?: string; suggestion?: string }>();
    const t = useTranslations("recurring.form");
    const form = useFormData<Start>(["rule", id ?? key ?? "new"], async (signal) => {
        const [accounts, categories, projects, rule, suggestions] = await Promise.all([
            getData<Account[]>("/accounts", undefined, signal),
            getData<Category[]>("/categories", undefined, signal),
            getData<Project[]>("/projects", undefined, signal),
            id ? getData<RecurringRule>(`/recurring-rules/${encodeURIComponent(id)}`, undefined, signal) : null,
            key ? getData<RecurringSuggestion[]>("/recurring-rules/suggestions", undefined, signal) : [],
        ]);
        return { accounts, categories, projects, rule, suggestion: suggestions.find((s) => s.key === key) ?? null };
    });
    return (
        <FormScreen title={id ? t("editTitle") : t("createTitle")}>
            <Loaded query={form}>{(data) => <RuleForm key={data.rule?.id ?? "new"} {...data} />}</Loaded>
        </FormScreen>
    );
}

function RuleForm({ accounts, categories, projects, rule, suggestion }: Start) {
    const t = useTranslations("recurring");
    const tForm = useTranslations("mobile.form");
    const tBills = useTranslations("mobile.bills");
    const tCancel = useTranslations("cancelBy");
    const tProjects = useTranslations("projects");
    const { user } = useAuth();
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const from = rule ?? suggestion;

    const [type, setType] = useState<"income" | "expense">(from?.type ?? "expense");
    // Gizlilik modunda öneri tutarı forma yazılmaz.
    const [amount, setAmount] = useState(rule === null && hidden ? "" : amountText(from?.amount, locale));
    const [varies, setVaries] = useState(from?.amount_varies ?? false);
    const [categoryId, setCategoryId] = useState<number | null>(from?.category_id ?? null);
    const [description, setDescription] = useState(from?.description ?? "");
    const [accountId, setAccountId] = useState<number | null>(from?.account_id ?? accounts[0]?.id ?? null);
    const [projectId, setProjectId] = useState(rule?.project_id ?? NONE);
    const [frequency, setFrequency] = useState(from?.frequency ?? "monthly");
    const [interval, setInterval] = useState("1");
    const [start, setStart] = useState(suggestion?.next_date ?? isoDate(new Date()));
    const [end, setEnd] = useState<string | null>(rule?.end_date ?? null);
    const today = isoDate(new Date());
    // Geçmiş iptal günü artık hatırlatılmaz; web'deki gibi boş gelir.
    const [cancelBy, setCancelBy] = useState(rule?.cancel_by && rule.cancel_by >= today ? rule.cancel_by : null);
    const currency = accounts.find((a) => a.id === accountId)?.currency ?? rule?.currency ?? user?.currency ?? "TRY";

    const submit = () => {
        if (amount.trim() === "") return setError(tForm("amountRequired"));
        if (categoryId === null) return setError(tForm("categoryRequired"));
        const common = { type, category_id: categoryId, amount: normalizeAmountInput(amount), amount_varies: varies, description: description.trim() || null, project_id: projectId || null, end_date: end, cancel_by: type === "expense" ? cancelBy : null };
        if (rule) {
            // Değişmeyen hesap gönderilmez: arşivlenmiş olabilir.
            const body = { ...common, account_id: accountId === rule.account_id ? undefined : accountId };
            void save({ name: "save", send: () => request("PUT", `/recurring-rules/${rule.id}`, { body }), done: t("toast.updated"), failed: t("toast.saveFailed") });
        } else {
            const body = { ...common, account_id: accountId, frequency, interval: Number(interval) || 1, start_date: start };
            void save({
                name: "save",
                send: (idempotencyKey) => request<{ data: RecurringRule }>("POST", "/recurring-rules", { body, idempotencyKey }),
                done: ({ data }) => (data.occurrence_count > 0 ? t("toast.createdWithBackfill", { count: data.occurrence_count }) : t("toast.created")),
                failed: t("toast.saveFailed"),
            });
        }
    };

    return (
        <>
            <Segments label={t("form.typeLegend")} value={type} onChange={setType} options={[{ value: "expense", label: t("form.expense") }, { value: "income", label: t("form.income") }]} />
            <Field label={t("form.amount", { currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
            <Toggle label={tBills("varies")} hint={tBills("variesHint")} value={varies} onChange={setVaries} />
            <Select label={t("form.category")} placeholder={t("form.categoryPlaceholder")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setCategoryId} />
            <Field label={`${t("form.description")} ${t("form.optional")}`} value={description} onChangeText={setDescription} placeholder={t("form.descriptionPlaceholder")} maxLength={255} />
            {accounts.length > 1 && <Select label={t("form.account")} options={accounts.map((a) => ({ value: a.id, label: a.name, detail: a.currency }))} value={accountId} onChange={setAccountId} />}
            {rule === null && (
                <>
                    <View style={{ flexDirection: "row", gap: 12, alignItems: "flex-end" }}>
                        <View style={{ width: 72 }}><Field label={t("form.every")} value={interval} onChangeText={setInterval} keyboardType="number-pad" maxLength={2} /></View>
                        <View style={{ flex: 1 }}>
                            <Segments label={t("form.frequency")} value={frequency} onChange={setFrequency} options={[{ value: "weekly", label: t("unit.weekly") }, { value: "monthly", label: t("unit.monthly") }, { value: "yearly", label: t("unit.yearly") }]} />
                        </View>
                    </View>
                    <View style={{ gap: 6 }}>
                        <DateField label={t("form.start")} value={start} onChange={setStart} />
                        <Text size="small" tone="ink3">{t("form.startHint")}</Text>
                    </View>
                </>
            )}
            <View style={{ gap: 6 }}>
                <DateField label={`${t("form.end")} ${t("form.optional")}`} value={end} onChange={setEnd} onClear={() => setEnd(null)} min={rule?.start_date ?? start} />
                <Text size="small" tone="ink3">{t("form.endHint")}</Text>
            </View>
            {projects.length > 0 && (
                <View style={{ gap: 6 }}>
                    <Select
                        label={tProjects("transaction.label")}
                        options={[{ value: NONE, label: tProjects("transaction.none") }, ...projects.map((p) => ({ value: p.id, label: p.name, detail: p.status === "finished" ? tProjects("finished") : undefined }))]}
                        value={projectId}
                        onChange={setProjectId}
                    />
                    <Text size="small" tone="ink3">{tProjects("auto.recurringHint")}</Text>
                </View>
            )}
            {type === "expense" && (
                <View style={{ gap: 6 }}>
                    <DateField label={`${tCancel("label")} ${t("form.optional")}`} value={cancelBy} onChange={setCancelBy} onClear={() => setCancelBy(null)} min={today} />
                    <Text size="small" tone="ink3">{tCancel("hint")}</Text>
                </View>
            )}
            {rule && <Text size="small" tone="ink3">{t("form.scheduleLocked")}</Text>}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : rule ? t("form.save") : t("form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {rule && <RuleActions rule={rule} busy={busy} save={save} />}
        </>
    );
}

function RuleActions({ rule, busy, save }: { rule: RecurringRule } & Pick<ReturnType<typeof useWrite>, "busy" | "save">) {
    const t = useTranslations("recurring");
    const name = rule.description || rule.category;
    const pause = () => save({ name: "pause", send: () => request("PUT", `/recurring-rules/${rule.id}`, { body: { paused: !rule.paused } }), done: rule.paused ? t("toast.resumed") : t("toast.paused"), failed: t("toast.saveFailed") });
    const remove = async () => {
        if (!(await confirm(t("toast.confirmDelete", { name }), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/recurring-rules/${rule.id}`), done: t("toast.deleted"), failed: t("toast.deleteFailed") });
    };
    return (
        <>
            {rule.next_run_on !== null && <Button variant="quiet" label={rule.paused ? t("list.resume") : t("list.pause")} busy={busy === "pause"} disabled={busy !== null} onPress={() => void pause()} />}
            <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
        </>
    );
}
