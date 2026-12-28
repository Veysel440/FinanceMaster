import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { autosavePayload, type Autosave } from "@shared/utils/autosave.ts";
import { getData, request } from "@/api/client";
import type { Account, Goal } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text, Toggle } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

const DAYS = Array.from({ length: 28 }, (_, i) => i + 1);

/** Otomatik birikim planı: her ay sabit tutar ya da önceki ayın gelirinin yüzdesi. */
export default function AutosaveScreen() {
    const { goal: id = "" } = useLocalSearchParams<{ goal: string }>();
    const t = useTranslations("goals.list");
    const form = useFormData(["autosave", id], async (signal) => {
        const [goal, accounts] = await Promise.all([getData<Goal>(`/goals/${encodeURIComponent(id)}`, undefined, signal), getData<Account[]>("/accounts", undefined, signal)]);
        return { goal, accounts };
    });
    return (
        <FormScreen title={t("autosave")}>
            <Loaded query={form}>{(data) => <AutosaveForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function AutosaveForm({ goal, accounts }: { goal: Goal; accounts: Account[] }) {
    const t = useTranslations("goals.autosave");
    const tMobile = useTranslations("mobile.form");
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const plan = goal.autosave;
    const [mode, setMode] = useState<Autosave["mode"]>(plan?.mode ?? "fixed");
    const [amount, setAmount] = useState(amountText(plan?.amount, locale));
    const [percent, setPercent] = useState(amountText(plan?.percent, locale));
    const [day, setDay] = useState(plan?.day ?? 1);
    const [move, setMove] = useState(plan?.moves_money ?? false);
    const [from, setFrom] = useState(plan?.from_account_id ?? null);
    const [to, setTo] = useState(plan?.to_account_id ?? null);

    // Sunucu da denetler: kart olmayan, hedefle aynı para birimindeki hesaplar.
    const usable = accounts.filter((a) => a.type !== "credit_card" && a.currency === goal.currency).map((a) => ({ value: a.id, label: a.name }));

    const pickSource = (id: number) => {
        setFrom(id);
        if (id === to) setTo(null);
    };

    const submit = () => {
        if ((mode === "fixed" ? amount : percent).trim() === "") return setError(tMobile("amountRequired"));
        if (move && (from === null || to === null)) return setError(tMobile("accountsRequired"));
        const body = autosavePayload(
            {
                mode,
                day,
                amount: normalizeAmountInput(amount),
                percent: normalizeAmountInput(percent),
                moves_money: move,
                from_account_id: move ? from : null,
                to_account_id: move ? to : null,
            },
            false,
        );
        void save({ name: "save", send: () => request("PUT", `/goals/${goal.id}/autosave`, { body }), done: t("saved"), failed: t("failed") });
    };

    const remove = async () => {
        if (!(await confirm(t("removeConfirm"), { yes: t("remove"), no: t("cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/goals/${goal.id}/autosave`), done: t("removed"), failed: t("failed") });
    };

    return (
        <>
            <Segments label={t("legend")} value={mode} onChange={setMode} options={[{ value: "fixed", label: t("mode.fixed") }, { value: "percent", label: t("mode.percent") }]} />
            {mode === "fixed" ? (
                <Field label={t("amount", { currency: goal.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
            ) : (
                <Field label={t("percent")} value={percent} onChangeText={setPercent} placeholder="10" keyboardType="decimal-pad" />
            )}
            <Text size="small" tone="ink3">{mode === "fixed" ? t("fixedHint") : t("percentHint")}</Text>
            <Select label={t("day")} options={DAYS.map((d) => ({ value: d, label: t("dayOption", { day: d }) }))} value={day} onChange={setDay} />
            <Toggle label={t("move")} hint={t("moveHint")} value={move} onChange={setMove} />
            {move && (
                <>
                    <Select label={t("from")} placeholder={t("choose")} options={usable} value={from} onChange={pickSource} />
                    <Select label={t("to")} placeholder={t("choose")} options={usable.filter((a) => a.value !== from)} value={to} onChange={setTo} />
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("saving") : t("submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {plan && <Button variant="danger" label={t("remove")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
