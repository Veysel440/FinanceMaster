import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, ReconciliationState } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Toggle } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";
import { signedBalance } from "@/utils/reconcile";

/** Bankada görünen bakiye ve günü; kaydedince kayıtlarla karşılaştırılır (ADR 0037). */
export default function ReconcileBalanceScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("reconcile.form");
    const form = useFormData(["reconcile", id], async (signal) => {
        const path = `/accounts/${encodeURIComponent(id)}`;
        const [account, state] = await Promise.all([getData<Account>(path, undefined, signal), getData<ReconciliationState>(`${path}/reconciliation`, undefined, signal)]);
        return { account, state };
    });
    return (
        <FormScreen title={t(form.data?.state.open ? "change" : "title")}>
            <Loaded query={form}>{(data) => <BalanceForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function BalanceForm({ account, state }: { account: Account; state: ReconciliationState }) {
    const t = useTranslations("reconcile.form");
    const tMobile = useTranslations("mobile");
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const card = account.type === "credit_card";
    const suffix = card ? "Card" : account.type === "cash" ? "Cash" : "";
    const current = state.open?.reconciliation ?? null;
    const bank = current?.bank_balance;
    const today = isoDate(new Date());
    const [amount, setAmount] = useState(bank === undefined || hidden ? "" : amountText(bank.replace("-", ""), locale));
    const [opposite, setOpposite] = useState(bank !== undefined && minorOf(bank) !== 0 && minorOf(bank) < 0 !== card);
    const [day, setDay] = useState(current?.statement_on ?? today);

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        const body = { bank_balance: signedBalance(amount, card, opposite), statement_on: day };
        void save({ name: "save", send: () => request<{ message: string }>("POST", `/accounts/${account.id}/reconciliation`, { body }), done: ({ message }) => message, failed: tMobile("error.failed") });
    };

    return (
        <>
            <Field label={`${t(`amount${suffix}`)} (${account.currency})`} hint={t(`hint${suffix}`)} value={amount} onChangeText={setAmount} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" autoFocus />
            {suffix !== "Cash" && <Toggle label={t(card ? "oppositeCard" : "opposite")} value={opposite} onChange={setOpposite} />}
            <DateField label={t("date")} value={day} onChange={setDay} min={state.last?.statement_on} max={today} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(current ? "update" : "submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
