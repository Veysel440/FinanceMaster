import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { ItemKind, NetWorthItem } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

const KINDS: ItemKind[] = ["home", "vehicle", "investment", "other_asset", "loan", "other_debt"];
const DEBTS: ItemKind[] = ["loan", "other_debt"];
const CURRENCIES = ["TRY", "USD", "EUR"] as const;

/** Elle izlenen yeni varlık ya da borç; `id` verilirse adı ve kapanış tarihi. */
export default function NetWorthItemFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("networth");
    const form = useFormData(["net-worth-item", id ?? "new"], async (signal) => (id ? getData<NetWorthItem>(`/net-worth/items/${encodeURIComponent(id)}`, undefined, signal) : null));
    return (
        <FormScreen title={t(id ? "item.edit" : "form.title")}>
            <Loaded query={form}>{(item) => (item ? <EditItem item={item} /> : <NewItem />)}</Loaded>
        </FormScreen>
    );
}

function NewItem() {
    const t = useTranslations("networth");
    const tMobile = useTranslations("mobile.error");
    const { user } = useAuth();
    const { busy, error, save } = useWrite();
    const today = isoDate(new Date());
    const [name, setName] = useState("");
    const [kind, setKind] = useState<ItemKind>("home");
    const [amount, setAmount] = useState("");
    const [currency, setCurrency] = useState<NetWorthItem["currency"]>(user?.currency ?? "TRY");
    const [day, setDay] = useState(today);

    // Eksik alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = { name: name.trim(), kind, amount: normalizeAmountInput(amount), currency, valued_on: day };
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/net-worth/items", { body, idempotencyKey }), done: t("toast.created"), failed: tMobile("failed") });
    };

    return (
        <>
            <Field label={t("form.name")} value={name} onChangeText={setName} placeholder={t("form.namePlaceholder")} maxLength={80} />
            <Select label={t("form.kind")} options={KINDS.map((k) => ({ value: k, label: t(`types.${k}`), detail: t(DEBTS.includes(k) ? "form.debts" : "form.assets") }))} value={kind} onChange={setKind} />
            <View style={{ gap: 6 }}>
                <Field label={t("form.amount")} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
                <Text size="small" tone="ink3">{t("form.amountHint")}</Text>
            </View>
            <Segments label={t("form.currency")} value={currency} onChange={setCurrency} options={CURRENCIES.map((c) => ({ value: c, label: c }))} />
            <DateField label={t("form.valuedOn")} value={day} onChange={setDay} max={today} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function EditItem({ item }: { item: NetWorthItem }) {
    const t = useTranslations("networth");
    const tMobile = useTranslations("mobile");
    const tNav = useTranslations("common.nav");
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(item.name);
    const [closed, setClosed] = useState(item.closed_on);

    const submit = () => {
        if (name.trim() === "") return setError(tMobile("form.titleRequired"));
        void save({ name: "save", send: () => request("PUT", `/net-worth/items/${item.id}`, { body: { name: name.trim(), closed_on: closed } }), done: t("toast.updated"), failed: tMobile("error.failed") });
    };

    const remove = async () => {
        if (!(await confirm(t("item.confirmDelete", { name: item.name }), { yes: t("item.delete"), no: tNav("close") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/net-worth/items/${item.id}`), done: t("toast.deleted"), failed: tMobile("error.failed") }, () => router.dismissTo("/net-varlik"));
    };

    return (
        <>
            <Field label={t("form.name")} value={name} onChangeText={setName} maxLength={80} />
            <View style={{ gap: 6 }}>
                <DateField label={t("item.closedOn")} value={closed} onChange={setClosed} onClear={() => setClosed(null)} max={isoDate(new Date())} />
                <Text size="small" tone="ink3">{t("item.closedOnHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("item.save")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            <View style={{ gap: 6 }}>
                <Button variant="danger" label={t("item.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
                <Text size="small" tone="ink3">{t("item.deleteHint")}</Text>
            </View>
        </>
    );
}
