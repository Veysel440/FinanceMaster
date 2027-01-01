import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { RentTax, Transaction } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";
import { KINDS, MAX_NOTE } from "@/utils/rentTax";

/** Evin gerçek gideri (ADR 0092): `transaction` verilirse o işlemden doldurulur. */
export default function RentExpenseScreen() {
    const { year, transaction } = useLocalSearchParams<{ year: string; transaction?: string }>();
    const t = useTranslations("rentTax");
    const form = useFormData(["rent-expense", year, transaction ?? ""], async (signal) => {
        const [report, payment] = await Promise.all([getData<RentTax>("/rent-tax", { year }, signal), transaction ? getData<Transaction>(`/transactions/${encodeURIComponent(transaction)}`, undefined, signal) : null]);
        return { report, payment };
    });
    return (
        <FormScreen title={t("expenses.add")}>
            <Loaded query={form}>{(data) => (data.report.homes.length === 0 ? <Notice tone="accent">{t("empty")}</Notice> : <ExpenseForm {...data} />)}</Loaded>
        </FormScreen>
    );
}

function ExpenseForm({ report: { homes, year }, payment }: { report: RentTax; payment: Transaction | null }) {
    const t = useTranslations("rentTax.expenses");
    const tForm = useTranslations("rentTax.form");
    const tAnswers = useTranslations("rentTax.answers");
    const tToast = useTranslations("rentTax.toast");
    const tError = useTranslations("mobile.error");
    const { locale } = usePreferences();
    const { busy, error, save } = useWrite();
    const [home, setHome] = useState(homes[0].id);
    const [kind, setKind] = useState<(typeof KINDS)[number] | null>(null);
    const [day, setDay] = useState(payment?.date.slice(0, 10) ?? null);
    const [amount, setAmount] = useState(payment ? amountText(((minorOf(payment.amount) - minorOf(payment.refunded_amount)) / 100).toFixed(2), locale) : "");
    const [note, setNote] = useState((payment?.description ?? "").slice(0, MAX_NOTE));
    const today = isoDate(new Date());
    const last = `${year}-12-31`;

    // Eksik ya da hatalı alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = { year, home, kind, spent_on: day, amount: normalizeAmountInput(amount), note: note.trim() || null, transaction_id: payment?.id ?? null };
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/rent-tax/expenses", { body, idempotencyKey }), done: tToast("expenseAdded"), failed: tError("failed") });
    };
    return (
        <>
            {payment && <Text tone="ink2">{t("fromTransaction")}</Text>}
            <Select label={t("fields.home")} options={homes.map((h) => ({ value: h.id, label: h.name }))} value={home} onChange={setHome} />
            <View style={{ gap: 6 }}>
                <Select label={t("fields.kind")} placeholder={tAnswers("choose")} options={KINDS.map((value) => ({ value, label: t(`kinds.${value}`) }))} value={kind} onChange={setKind} />
                <Text size="small" tone="ink3">{t("kindHint")}</Text>
            </View>
            <DateField label={t("fields.spent_on")} value={day} onChange={setDay} min={`${year}-01-01`} max={last < today ? last : today} />
            <Field label={t("fields.amount")} hint={t("hint")} value={amount} onChangeText={setAmount} keyboardType="decimal-pad" />
            <Field label={t("fields.note")} value={note} onChangeText={setNote} maxLength={MAX_NOTE} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={tForm("add")} busy={busy !== null} onPress={submit} />
        </>
    );
}
