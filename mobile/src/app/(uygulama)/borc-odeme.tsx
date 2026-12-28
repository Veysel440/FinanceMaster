import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, PersonalDebt } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";

/** Kişiyle borcun geri ödemesi. */
export default function DebtPaymentScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("debts");
    const form = useFormData(["debt-payment", id], async (signal) => {
        const [debt, accounts] = await Promise.all([getData<PersonalDebt>(`/personal-debts/${encodeURIComponent(id)}`, undefined, signal), getData<Account[]>("/accounts", undefined, signal)]);
        return { debt, accounts: accounts.filter((a) => a.type !== "credit_card" && a.currency === debt.currency) };
    });
    const title = form.data ? t(form.data.debt.direction === "lent" ? "person.payLent" : "person.payBorrowed") : t("title");
    return (
        <FormScreen title={title}>
            <Loaded query={form}>{(data) => <DebtPaymentForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function DebtPaymentForm({ debt, accounts }: { debt: PersonalDebt; accounts: Account[] }) {
    const t = useTranslations("debts.person");
    const tMobile = useTranslations("mobile");
    const tToast = useTranslations("debts.toast");
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [amount, setAmount] = useState(hidden ? "" : amountText(debt.remaining, locale));
    const [day, setDay] = useState(today);
    const [accountId, setAccountId] = useState(0);

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        const body = { amount: normalizeAmountInput(amount), paid_on: day, account_id: accountId || null };
        void save({ name: "save", send: (idempotencyKey) => request("POST", `/personal-debts/${debt.id}/payments`, { body, idempotencyKey }), done: tToast("paid"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Field label={`${t("amount")} (${debt.currency})`} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
            <DateField label={t("date")} value={day} onChange={setDay} min={debt.opened_on} max={today} />
            <View style={{ gap: 6 }}>
                <Select label={`${t("account")} ${t("optional")}`} options={[{ value: 0, label: t("noAccount") }, ...accounts.map((a) => ({ value: a.id, label: a.name }))]} value={accountId} onChange={setAccountId} />
                <Text size="small" tone="ink3">{t("accountHint")}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("paySubmit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
