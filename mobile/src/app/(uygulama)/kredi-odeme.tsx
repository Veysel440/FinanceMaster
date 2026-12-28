import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Loan } from "@/api/types";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

const EFFECTS = ["shorter", "lighter", "close"] as const;

/** Taksit dışında ödeme: ara ödeme ya da erken kapama. */
export default function LoanPaymentScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("debts.extra");
    const form = useFormData(["loan-payment", id], (signal) => getData<Loan>(`/loans/${encodeURIComponent(id)}`, undefined, signal));
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(loan) => <LoanPaymentForm loan={loan} />}</Loaded>
        </FormScreen>
    );
}

function LoanPaymentForm({ loan }: { loan: Loan }) {
    const t = useTranslations("debts");
    const tMobile = useTranslations("mobile");
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [amount, setAmount] = useState("");
    const [day, setDay] = useState(today);
    const [effect, setEffect] = useState<(typeof EFFECTS)[number]>("shorter");

    const submit = () => {
        if (amount.trim() === "") return setError(tMobile("form.amountRequired"));
        const close = effect === "close";
        const body = { amount: normalizeAmountInput(amount), paid_on: day, effect: close ? undefined : effect };
        void save({
            name: "save",
            send: (idempotencyKey) => request("POST", `/loans/${loan.id}/${close ? "close" : "extra-payments"}`, { body, idempotencyKey }),
            done: t(close ? "toast.closed" : "toast.extra"),
            failed: tMobile("error.failed"),
        });
    };

    return (
        <>
            <Field label={`${t("extra.amount")} (${loan.currency})`} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" autoFocus />
            <DateField label={t("extra.date")} value={day} onChange={setDay} min={loan.payments?.[0]?.paid_on ?? loan.opened_on} max={today} />
            <Select label={t("extra.effect")} options={EFFECTS.map((e) => ({ value: e, label: t(`extra.${e}`) }))} value={effect} onChange={setEffect} />
            <Text size="small" tone="ink3">{t("extra.hint")} {t("extra.approx")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("extra.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
