import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Project } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

const CURRENCIES = ["TRY", "USD", "EUR"] as const;

/** Yeni proje ya da `id` verilirse var olanın düzeltilmesi. */
export default function ProjectFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("projects.form");
    const form = useFormData(["project", id ?? "new"], async (signal) => ({ project: id ? await getData<Project>(`/projects/${encodeURIComponent(id)}`, undefined, signal) : null }));
    return (
        <FormScreen title={t(id ? "titleEdit" : "titleNew")}>
            <Loaded query={form}>{(data) => <ProjectForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function ProjectForm({ project }: { project: Project | null }) {
    const t = useTranslations("projects");
    const tMobile = useTranslations("mobile");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(project?.name ?? "");
    const [kind, setKind] = useState(project?.kind ?? "limited");
    const [starts, setStarts] = useState(project?.starts_on ?? null);
    const [ends, setEnds] = useState(project?.ends_on ?? null);
    const [budget, setBudget] = useState(amountText(project?.budget?.amount, locale));
    const [currency, setCurrency] = useState<string>(project?.budget?.currency ?? user?.currency ?? "TRY");

    const submit = () => {
        if (name.trim() === "") return setError(tMobile("form.titleRequired"));
        const amount = normalizeAmountInput(budget) || null;
        const body = { name: name.trim(), kind, starts_on: starts, ends_on: ends, budget: amount, budget_currency: amount && currency };
        void save({
            name: "save",
            send: (idempotencyKey) => (project ? request("PUT", `/projects/${project.id}`, { body }) : request("POST", "/projects", { body, idempotencyKey })),
            done: t(project ? "toast.updated" : "toast.created"),
            failed: tMobile("error.failed"),
        });
    };

    const remove = async () => {
        if (project === null || !(await confirm(t("list.confirmDelete"), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/projects/${project.id}`), done: t("toast.deleted"), failed: tMobile("error.failed") }, () => router.dismissTo("/projeler"));
    };

    return (
        <>
            <Field label={t("form.name")} value={name} onChangeText={setName} placeholder={t("form.namePlaceholder")} maxLength={80} />
            <View style={{ gap: 6 }}>
                <Segments label={t("form.kind")} value={kind} onChange={setKind} options={(["limited", "ongoing"] as const).map((value) => ({ value, label: t(`kinds.${value}`) }))} />
                <Text size="small" tone="ink3">{t(`kindHints.${kind}`)}</Text>
            </View>
            <DateField label={t("form.starts")} value={starts} onChange={setStarts} onClear={() => setStarts(null)} />
            <View style={{ gap: 6 }}>
                <DateField label={t("form.ends")} value={ends} onChange={setEnds} onClear={() => setEnds(null)} min={starts ?? undefined} />
                <Text size="small" tone="ink3">{t("form.endsHint")}</Text>
            </View>
            <View style={{ gap: 6 }}>
                <View style={{ flexDirection: "row", gap: 12 }}>
                    <View style={{ flex: 1 }}><Field label={t("form.budget")} value={budget} onChangeText={setBudget} placeholder="0,00" keyboardType="decimal-pad" /></View>
                    <View style={{ width: 108 }}><Select label={t("form.currency")} options={CURRENCIES.map((value) => ({ value, label: value }))} value={currency} onChange={setCurrency} /></View>
                </View>
                <Text size="small" tone="ink3">{t("form.budgetHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(project ? "form.update" : "form.create")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {project && <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
