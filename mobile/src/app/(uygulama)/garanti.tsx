import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Transaction, Warranty } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { LEGAL_MONTHS, MAX_NAME } from "@/utils/warranty";

/** Garantisi izlenen ürün (ADR 0086): `id` verilirse düzeltme, `transaction` verilirse o harcamadan ekleme. */
export default function WarrantyFormScreen() {
    const { id, transaction } = useLocalSearchParams<{ id?: string; transaction?: string }>();
    const t = useTranslations("warranty");
    const form = useFormData(["warranty", id ?? "new", transaction ?? ""], async (signal) => {
        if (id) return { item: (await getData<Warranty[]>("/warranties", undefined, signal)).find((w) => w.id === Number(id)) ?? null, purchase: null };
        return { item: null, purchase: transaction ? await getData<Transaction>(`/transactions/${encodeURIComponent(transaction)}`, undefined, signal) : null };
    });
    return (
        <FormScreen title={t(id ? "form.titleEdit" : "form.titleNew")}>
            <Loaded query={form}>{(data) => (id && data.item === null ? <Notice tone="accent">{t("empty")}</Notice> : <WarrantyForm {...data} />)}</Loaded>
        </FormScreen>
    );
}

function WarrantyForm({ item, purchase }: { item: Warranty | null; purchase: Transaction | null }) {
    const t = useTranslations("warranty");
    const tError = useTranslations("mobile.error");
    const { date } = useFormat();
    const { busy, error, save } = useWrite();
    const [name, setName] = useState(item?.name ?? (purchase?.description ?? "").slice(0, MAX_NAME));
    const [seller, setSeller] = useState(item?.seller ?? "");
    const [place, setPlace] = useState<"online" | "store">(item === null || item.online ? "online" : "store");
    const [day, setDay] = useState(item?.delivered_on ?? purchase?.date.slice(0, 10) ?? null);
    const [returnDays, setReturnDays] = useState(item?.return_days?.toString() ?? "");
    const [months, setMonths] = useState(String(item?.warranty_months ?? LEGAL_MONTHS));
    const [repairDays, setRepairDays] = useState(String(item?.repair_days ?? 0));

    // Eksik ya da hatalı alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = { name: name.trim(), seller: seller.trim() || null, online: place === "online", delivered_on: day, return_days: returnDays.trim() || null, warranty_months: months.trim() };
        void save(
            item
                ? { name: "save", send: () => request("PUT", `/warranties/${item.id}`, { body: { ...body, repair_days: repairDays.trim() } }), done: t("toast.updated"), failed: tError("failed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/warranties", { body: { ...body, transaction_id: purchase?.id ?? null }, idempotencyKey }), done: t("toast.added"), failed: tError("failed") },
        );
    };
    const remove = async () => {
        if (item === null || !(await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/warranties/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
    };

    return (
        <>
            {purchase && <Text tone="ink2">{t("form.linked", { item: `${purchase.description || purchase.category} · ${date(purchase.date)}` })}</Text>}
            <Field label={t("form.fields.name")} value={name} onChangeText={setName} maxLength={MAX_NAME} />
            <Field label={t("form.fields.seller")} value={seller} onChangeText={setSeller} maxLength={MAX_NAME} />
            <View style={{ gap: 6 }}>
                <Text size="small" tone="ink2" font="strong">{t("form.fields.online")}</Text>
                <Segments label={t("form.fields.online")} value={place} onChange={setPlace} options={[{ value: "online", label: t("online") }, { value: "store", label: t("store") }]} />
            </View>
            <DateField label={t("form.fields.delivered_on")} value={day} onChange={setDay} max={isoDate(new Date())} />
            <Field label={t("form.fields.return_days")} hint={t("form.returnHint")} value={returnDays} onChangeText={setReturnDays} keyboardType="number-pad" maxLength={3} />
            <Field label={t("form.fields.warranty_months")} hint={t("form.warrantyHint")} value={months} onChangeText={setMonths} keyboardType="number-pad" maxLength={3} />
            {item && <Field label={t("form.fields.repair_days")} hint={t("form.repairHint")} value={repairDays} onChangeText={setRepairDays} keyboardType="number-pad" maxLength={4} />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(item ? "form.save" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {item && <Button variant="danger" label={t("delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
