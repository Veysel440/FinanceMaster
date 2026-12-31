import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Project, Vehicle } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";
import { DATES, MAX_NAME } from "@/utils/vehicle";

/** Listede "yok" seçeneğinin değeri. */
const NONE = 0;

/** İzlenen araç (ADR 0089): `id` verilirse düzeltme. */
export default function VehicleFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("vehicle");
    const form = useFormData(["vehicle", id ?? "new"], async (signal) => {
        const [vehicles, projects] = await Promise.all([id ? getData<Vehicle[]>("/vehicles", undefined, signal) : [], getData<Project[]>("/projects", undefined, signal)]);
        return { item: vehicles.find((v) => v.id === Number(id)) ?? null, projects: projects.filter((p) => p.kind === "ongoing") };
    });
    return (
        <FormScreen title={t(id ? "form.titleEdit" : "form.titleNew")}>
            <Loaded query={form}>{(data) => (id && data.item === null ? <Notice tone="accent">{t("empty")}</Notice> : <VehicleForm {...data} />)}</Loaded>
        </FormScreen>
    );
}

function VehicleForm({ item, projects }: { item: Vehicle | null; projects: Project[] }) {
    const t = useTranslations("vehicle");
    const tError = useTranslations("mobile.error");
    const { locale } = usePreferences();
    const { busy, error, save } = useWrite();
    const [name, setName] = useState(item?.name ?? "");
    const [days, setDays] = useState(() => Object.fromEntries(DATES.map((field) => [field, item?.[field] ?? null])) as Record<(typeof DATES)[number], string | null>);
    const [mtv, setMtv] = useState<"yes" | "no">(item === null || item.mtv ? "yes" : "no");
    const [amount, setAmount] = useState(amountText(item?.mtv_amount ?? undefined, locale));
    const [projectId, setProjectId] = useState(item?.project_id ?? NONE);

    const submit = () => {
        const body = { name: name.trim(), ...days, mtv: mtv === "yes", mtv_amount: amount.trim() === "" ? null : normalizeAmountInput(amount), project_id: projectId || null };
        void save(
            item
                ? { name: "save", send: () => request("PUT", `/vehicles/${item.id}`, { body }), done: t("toast.updated"), failed: tError("failed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/vehicles", { body, idempotencyKey }), done: t("toast.added"), failed: tError("failed") },
        );
    };
    const remove = async () => {
        if (item === null || !(await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/vehicles/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
    };

    return (
        <>
            <Field label={t("form.fields.name")} hint={t("form.nameHint")} value={name} onChangeText={setName} maxLength={MAX_NAME} />
            <Text size="small" tone="ink3">{t("form.dateHint")}</Text>
            {DATES.map((field) => (
                <DateField key={field} label={t(`form.fields.${field}`)} value={days[field]} onChange={(day) => setDays((d) => ({ ...d, [field]: day }))} onClear={() => setDays((d) => ({ ...d, [field]: null }))} />
            ))}
            <View style={{ gap: 6 }}>
                <Text size="small" tone="ink2" font="strong">{t("form.fields.mtv")}</Text>
                <Segments label={t("form.fields.mtv")} value={mtv} onChange={setMtv} options={[{ value: "yes", label: t("form.mtvYes") }, { value: "no", label: t("form.mtvNo") }]} />
            </View>
            {mtv === "yes" && <Field label={t("form.fields.mtv_amount")} hint={t("form.mtvHint")} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />}
            <View style={{ gap: 6 }}>
                <Select label={t("form.fields.project_id")} options={[{ value: NONE, label: t("form.noProject") }, ...projects.map((p) => ({ value: p.id, label: p.name }))]} value={projectId} onChange={setProjectId} />
                <Text size="small" tone="ink3">{t("form.projectHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(item ? "form.save" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {item && <Button variant="danger" label={t("delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
