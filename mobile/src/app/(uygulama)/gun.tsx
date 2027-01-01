import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { SavingsCircle } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { decimalInput, decimalText } from "@/utils/assets";
import { ASSETS, FREQUENCIES, parseTurns } from "@/utils/circle";
import { isoDate } from "@/utils/format";

/** Altın ya da para günü (ADR 0093): `id` verilirse düzeltme. */
export default function CircleFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("circle");
    const form = useFormData(["savings-circle", id ?? "new"], async (signal) => ({
        item: id ? ((await getData<SavingsCircle[]>("/savings-circles", undefined, signal)).find((c) => c.id === Number(id)) ?? null) : null,
    }));
    return (
        <FormScreen title={t(id ? "form.titleEdit" : "form.titleNew")}>
            <Loaded query={form}>{({ item }) => (id && item === null ? <Notice tone="accent">{t("empty")}</Notice> : <CircleForm item={item} />)}</Loaded>
        </FormScreen>
    );
}

function CircleForm({ item }: { item: SavingsCircle | null }) {
    const t = useTranslations("circle");
    const tError = useTranslations("mobile.error");
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(item?.name ?? "");
    const [asset, setAsset] = useState<SavingsCircle["asset"]>(item?.asset ?? "quarter");
    const [quantity, setQuantity] = useState(item ? decimalText(item.quantity, locale) : "1");
    const [rounds, setRounds] = useState(item ? String(item.rounds.length) : "");
    const [shares, setShares] = useState(String(item?.shares ?? 1));
    const [turns, setTurns] = useState(item?.rounds.filter((r) => r.mine).map((r) => r.number).join(", ") ?? "");
    const [frequency, setFrequency] = useState<SavingsCircle["frequency"]>(item?.frequency ?? "monthly");
    const [starts, setStarts] = useState(item?.starts_on ?? isoDate(new Date()));

    const submit = () => {
        const mine = parseTurns(turns);
        if (mine === null) return setError(t("error.turns"));
        const body = { name: name.trim(), asset, quantity: decimalInput(quantity, locale), rounds: rounds.trim() || null, shares: shares.trim() || null, turns: mine, frequency, starts_on: starts };
        void save(
            item
                ? { name: "save", send: () => request("PUT", `/savings-circles/${item.id}`, { body }), done: t("toast.updated"), failed: tError("failed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/savings-circles", { body, idempotencyKey }), done: t("toast.added"), failed: tError("failed") },
        );
    };
    const remove = async () => {
        if (item === null || !(await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/savings-circles/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
    };

    return (
        <>
            {item && <Text tone="ink2">{t("form.editHint")}</Text>}
            <Field label={t("form.fields.name")} hint={t("form.nameHint")} value={name} onChangeText={setName} maxLength={80} autoComplete="off" />
            <Select label={t("form.fields.asset")} options={ASSETS.map((value) => ({ value, label: t(`asset.${value}`) }))} value={asset} onChange={setAsset} />
            <Field label={t("form.fields.quantity")} hint={t("form.quantityHint")} value={quantity} onChangeText={setQuantity} keyboardType="decimal-pad" />
            <Field label={t("form.fields.rounds")} hint={t("form.roundsHint")} value={rounds} onChangeText={setRounds} keyboardType="number-pad" maxLength={2} />
            <Field label={t("form.fields.shares")} value={shares} onChangeText={setShares} keyboardType="number-pad" maxLength={1} />
            <Field label={t("form.fields.turns")} hint={t("form.turnsHint")} value={turns} onChangeText={setTurns} keyboardType="numbers-and-punctuation" maxLength={60} autoComplete="off" />
            <Select label={t("form.fields.frequency")} options={FREQUENCIES.map((value) => ({ value, label: t(`frequency.${value}`) }))} value={frequency} onChange={setFrequency} />
            <DateField label={t("form.fields.starts_on")} value={starts} onChange={setStarts} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(item ? "form.save" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {item && <Button variant="danger" label={t("delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
