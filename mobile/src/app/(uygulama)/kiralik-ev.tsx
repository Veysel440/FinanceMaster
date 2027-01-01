import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { RentTax, RentTaxSource } from "@/api/types";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { MAX_NAME } from "@/utils/rentTax";

/** Kiraya verilen ev (ADR 0091): `id` verilirse düzeltme. */
export default function RentalHomeFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("rentTax");
    const form = useFormData(["rental-home", id ?? "new"], async (signal) => {
        const [report, sources] = await Promise.all([id ? getData<RentTax>("/rent-tax", undefined, signal) : null, getData<RentTaxSource[]>("/rent-tax/sources", undefined, signal)]);
        return { home: report?.homes.find((h) => h.id === Number(id)) ?? null, sources };
    });
    return (
        <FormScreen title={t(id ? "form.titleEdit" : "form.titleNew")}>
            <Loaded query={form}>{(data) => (id && data.home === null ? <Notice tone="accent">{t("empty")}</Notice> : <HomeForm {...data} />)}</Loaded>
        </FormScreen>
    );
}

function HomeForm({ home, sources }: { home: RentTax["homes"][number] | null; sources: RentTaxSource[] }) {
    const t = useTranslations("rentTax");
    const tError = useTranslations("mobile.error");
    const { busy, error, save } = useWrite();
    const [name, setName] = useState(home?.name ?? "");
    const [source, setSource] = useState(home?.source ?? "");
    const [part, setPart] = useState(String(home?.share_part ?? 1));
    const [whole, setWhole] = useState(String(home?.share_whole ?? 1));

    const submit = () => {
        const body = { name: name.trim(), source: source || null, share_part: part.trim(), share_whole: whole.trim() };
        void save(
            home
                ? { name: "save", send: () => request("PUT", `/rent-tax/homes/${home.id}`, { body }), done: t("toast.updated"), failed: tError("failed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/rent-tax/homes", { body, idempotencyKey }), done: t("toast.added"), failed: tError("failed") },
        );
    };
    const remove = async () => {
        if (home === null || !(await confirm(t("home.confirmDelete"), { yes: t("home.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/rent-tax/homes/${home.id}`), done: t("toast.deleted"), failed: tError("failed") });
    };

    return (
        <>
            <Field label={t("form.name")} hint={t("form.nameHint")} value={name} onChangeText={setName} maxLength={MAX_NAME} />
            <View style={{ gap: 6 }}>
                <Select
                    label={t("form.source")}
                    options={[{ value: "", label: t("form.sourceNone") }, ...sources.map((s) => ({ value: s.source, label: s.name, detail: t(s.kind === "rule" ? "form.rules" : "form.categories") }))]}
                    value={source}
                    onChange={setSource}
                />
                <Text size="small" tone="ink3">{t("form.sourceHint")}</Text>
            </View>
            <View style={{ gap: 6 }}>
                <View style={{ flexDirection: "row", gap: 12 }}>
                    <View style={{ flex: 1 }}><Field label={t("form.share_part")} value={part} onChangeText={setPart} keyboardType="number-pad" maxLength={5} /></View>
                    <View style={{ flex: 1 }}><Field label={t("form.share_whole")} value={whole} onChangeText={setWhole} keyboardType="number-pad" maxLength={5} /></View>
                </View>
                <Text size="small" tone="ink3">{t("form.shareHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(home ? "form.save" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {home && <Button variant="danger" label={t("home.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
