import { useState } from "react";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Account } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { transferBody } from "@/utils/account";
import { amountText, isoDate } from "@/utils/format";

const option = (a: Account) => ({ value: a.id, label: a.name, detail: a.currency });

/** Hesaplar arası transfer. Düzeltilmez: yanlışsa hesaplar sayfasından silinip yenisi girilir. */
export default function TransferScreen() {
    const t = useTranslations("accounts.transferForm");
    const form = useFormData(["transfer"], (signal) => getData<Account[]>("/accounts", undefined, signal));
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(accounts) => (accounts.length < 2 ? <Text tone="ink2">{t("needTwo")}</Text> : <TransferForm accounts={accounts} />)}</Loaded>
        </FormScreen>
    );
}

function TransferForm({ accounts }: { accounts: Account[] }) {
    const t = useTranslations("accounts");
    const tMobile = useTranslations("mobile.form");
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [fromId, setFromId] = useState<number | null>(null);
    const [toId, setToId] = useState<number | null>(null);
    const [amount, setAmount] = useState("");
    const [received, setReceived] = useState("");
    const [date, setDate] = useState(isoDate(new Date()));
    const [note, setNote] = useState("");

    const from = accounts.find((a) => a.id === fromId);
    // Gönderen hesap alıcı listesinde yoktur; gönderen olarak seçilen alıcı boşalır.
    const targets = accounts.filter((a) => a.id !== fromId);
    const to = targets.find((a) => a.id === toId);
    const exchange = from !== undefined && to !== undefined && from.currency !== to.currency;

    const submit = () => {
        if (!from || !to) return setError(t("transferForm.chooseAccount"));
        // Farklı para biriminde giren tutar da zorunludur (ADR 0076).
        if (amount.trim() === "" || (exchange && received.trim() === "")) return setError(tMobile("amountRequired"));
        const body = transferBody(from, to, { amount, received, date, note });
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/transfers", { body, idempotencyKey }), done: t("toast.transferDone"), failed: t("toast.transferFailed") });
    };

    return (
        <>
            <Select label={t("transferForm.from")} placeholder={t("transferForm.chooseAccount")} options={accounts.map(option)} value={from?.id ?? null} onChange={setFromId} />
            <Select label={t("transferForm.to")} placeholder={t("transferForm.chooseAccount")} options={targets.map(option)} value={to?.id ?? null} onChange={setToId} />
            <Field label={from ? t("transferForm.amountWithCurrency", { currency: from.currency }) : t("transferForm.amount")} value={amount} onChangeText={setAmount} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />
            {exchange && <Field label={t("transferForm.toAmount", { currency: to.currency })} hint={t("transferForm.toAmountHint")} value={received} onChangeText={setReceived} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />}
            <DateField label={t("transferForm.date")} value={date} onChange={setDate} />
            <Field label={`${t("transferForm.note")} ${t("transferForm.optional")}`} value={note} onChangeText={setNote} maxLength={255} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy ? t("transferForm.submitting") : t("transferForm.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
