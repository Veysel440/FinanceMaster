import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { RecurringPending } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Tutarını bekleyen bir faturanın ödenen tutarı. */
export default function BillScreen() {
    const { rule = "", due = "" } = useLocalSearchParams<{ rule: string; due: string }>();
    const t = useTranslations("mobile.bills");
    // Bu arada ekstreden ya da web'den kapanmış olabilir: o zaman null.
    const form = useFormData(["bill", rule, due], async (signal) => (await getData<RecurringPending[]>("/recurring-rules/pending", undefined, signal)).find((p) => String(p.recurring_rule_id) === rule && p.due_on === due) ?? null);
    return (
        <FormScreen title={t("form")}>
            <Loaded query={form}>{(bill) => (bill ? <BillForm bill={bill} /> : <Text>{t("settled")}</Text>)}</Loaded>
        </FormScreen>
    );
}

function BillForm({ bill: { due_on: due, rule } }: { bill: RecurringPending }) {
    const t = useTranslations("mobile.bills");
    const tForm = useTranslations("mobile.form");
    const tNav = useTranslations("common.nav");
    const { date, money } = useFormat();
    const { busy, error, setError, save } = useWrite();
    const [amount, setAmount] = useState("");
    const [day, setDay] = useState(due);
    const name = rule.description || rule.category;
    const path = `/recurring-rules/${rule.id}/occurrences/${due}`;

    const submit = () => {
        if (amount.trim() === "") return setError(tForm("amountRequired"));
        const body = { amount: normalizeAmountInput(amount), date: day };
        void save({ name: "save", send: (idempotencyKey) => request("POST", `${path}/pay`, { body, idempotencyKey }), done: t("paid"), failed: t("failed") });
    };

    const skip = async () => {
        if (!(await confirm(t("skipConfirm", { name }), { yes: t("skip"), no: tNav("close") }))) return;
        await save({ name: "skip", send: () => request("POST", `${path}/skip`), done: t("skipped"), failed: t("failed") });
    };

    return (
        <>
            <Text tone="ink2">{[name, date(due), t("estimate", { amount: money(rule.amount, rule.currency) })].join(" · ")}</Text>
            <Field label={t("amount", { currency: rule.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" autoFocus />
            <DateField label={t("date")} value={day} onChange={setDay} max={isoDate(new Date())} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("pay")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            <Button variant="quiet" label={t("skip")} busy={busy === "skip"} disabled={busy !== null} onPress={() => void skip()} />
        </>
    );
}
