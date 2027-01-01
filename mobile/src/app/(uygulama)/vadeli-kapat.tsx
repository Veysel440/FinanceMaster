import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, TermDeposit } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { DepositAccount } from "@/ui/DepositAccount";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { depositAccounts } from "@/utils/deposit";
import { amountText, isoDate } from "@/utils/format";

/** Vadeli hesabı kapatma ya da erken bozma (ADR 0095, 0096). */
export default function DepositCloseScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("deposit");
    const form = useFormData(["term-deposit-close", id], async (signal) => {
        const [deposits, accounts] = await Promise.all([getData<TermDeposit[]>("/term-deposits", undefined, signal), getData<Account[]>("/accounts", undefined, signal)]);
        return { item: deposits.find((d) => d.id === Number(id) && d.closed_on === null), accounts };
    });
    return (
        <FormScreen title={t("form.titleClose")}>
            <Loaded query={form}>{({ item, accounts }) => (item ? <CloseForm item={item} accounts={depositAccounts(accounts, item.currency)} /> : <Notice tone="accent">{t("error.closed")}</Notice>)}</Loaded>
        </FormScreen>
    );
}

function CloseForm({ item, accounts }: { item: TermDeposit; accounts: Account[] }) {
    const t = useTranslations("deposit");
    const tMobile = useTranslations("mobile");
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const mature = item.left <= 0;
    const [day, setDay] = useState(mature ? item.matures_on : today);
    // Erken bozmada tutarı banka belirler; tahmin yazılmaz.
    const [received, setReceived] = useState(mature && !hidden ? amountText(item.total, locale) : "");
    const [account, setAccount] = useState(accounts.some((a) => a.id === item.account_id) ? (item.account_id ?? 0) : 0);

    const submit = () => {
        if (received.trim() === "") return setError(tMobile("form.amountRequired"));
        const body = { closed_on: day, received: normalizeAmountInput(received), account_id: account || null };
        void save({ name: "save", send: () => request("PUT", `/term-deposits/${item.id}/close`, { body }), done: t("toast.closed"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Text font="strong">{item.bank}</Text>
            {!mature && <Text tone="ink2">{t("form.earlyNote")}</Text>}
            <DateField label={t("form.fields.closed_on")} value={day} onChange={setDay} min={item.opened_on} max={today} />
            <Field label={`${t("form.fields.received")} (${item.currency})`} hint={t("form.receivedHint")} value={received} onChangeText={setReceived} placeholder="0,00" keyboardType="decimal-pad" />
            <DepositAccount kind="to" accounts={accounts} value={account} onChange={setAccount} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.close")} busy={busy !== null} onPress={submit} />
        </>
    );
}
