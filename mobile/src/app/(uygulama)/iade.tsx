import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { fromMinor } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { RefundIncome, Transaction } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, Loaded, Notice, Select, Sheet, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { refundable } from "@/utils/entry";
import { amountText, isoDate } from "@/utils/format";

/** Listede "hayır, yeni iade yaz" seçeneğinin değeri. */
const NONE = 0;

/** Harcamanın tam ya da kısmi iadesi (ADR 0071). İade gelir olarak kayıtlıysa o kayıt seçilir; para iki kez girmez. */
export default function RefundScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("web.refund");
    const form = useFormData(["refund", id], async (signal) => {
        const path = `/transactions/${encodeURIComponent(id)}`;
        const [entry, incomes] = await Promise.all([getData<Transaction>(path, undefined, signal), getData<RefundIncome[]>(`${path}/refund-incomes`, undefined, signal)]);
        return { entry, incomes };
    });
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(data) => <RefundForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function RefundForm({ entry, incomes }: { entry: Transaction; incomes: RefundIncome[] }) {
    const t = useTranslations("web.refund");
    const tMobile = useTranslations("mobile");
    const { money, date } = useFormat();
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const remaining = fromMinor(refundable(entry));
    const today = isoDate(new Date());
    const [incomeId, setIncomeId] = useState(NONE);
    const [amount, setAmount] = useState(hidden ? "" : amountText(remaining.toFixed(2), locale));
    const [day, setDay] = useState(today < entry.date ? entry.date : today);

    const submit = () => {
        if (incomeId === NONE && amount.trim() === "") return setError(tMobile("form.amountRequired"));
        const body = incomeId === NONE ? { amount: normalizeAmountInput(amount), date: day } : { income_transaction_id: incomeId };
        void save({ name: "save", send: (idempotencyKey) => request<{ message: string }>("POST", `/transactions/${entry.id}/refunds`, { body, idempotencyKey }), done: ({ message }) => message, failed: tMobile("error.failed") });
    };

    return (
        <>
            <Text tone="ink2">{t("note")}</Text>
            <Sheet>
                <Line label={entry.description || entry.category || "—"} hint={date(entry.date)}><Text>{money(entry.amount, entry.currency)}</Text></Line>
                <Line label={t("remaining")} last><Text font="strong">{money(remaining, entry.currency)}</Text></Line>
            </Sheet>
            {incomes.length > 0 && (
                <>
                    <Select
                        label={t("income")}
                        options={[{ value: NONE, label: t("incomeNone") }, ...incomes.map((i) => ({ value: i.id, label: [date(i.date), money(i.amount, entry.currency), i.description].filter(Boolean).join(" · ") }))]}
                        value={incomeId}
                        onChange={setIncomeId}
                    />
                    {incomeId !== NONE && <Text size="small" tone="ink3">{tMobile("refund.incomeChosen")}</Text>}
                </>
            )}
            {incomeId === NONE && (
                <>
                    <Field label={`${t("amount")} (${entry.currency})`} value={amount} onChangeText={setAmount} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />
                    <DateField label={t("date")} value={day} onChange={setDay} min={entry.date} />
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}
