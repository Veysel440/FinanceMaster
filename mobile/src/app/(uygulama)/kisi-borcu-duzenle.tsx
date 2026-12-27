import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, PersonalDebt } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

const CURRENCIES = ["TRY", "USD", "EUR"] as const;

/** Kişiyle yeni borç ya da `id` verilirse kişi, gün ve not. */
export default function PersonalDebtFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("debts.person");
    const form = useFormData(["personal-debt", id ?? "new"], async (signal) => {
        if (id) return { debt: await getData<PersonalDebt>(`/personal-debts/${encodeURIComponent(id)}`, undefined, signal), accounts: [] };
        return { debt: null, accounts: (await getData<Account[]>("/accounts", undefined, signal)).filter((a) => a.type !== "credit_card") };
    });
    return (
        <FormScreen title={t(id ? "edit" : "add")}>
            <Loaded query={form}>{({ debt, accounts }) => (debt ? <EditDebt debt={debt} /> : <NewDebt accounts={accounts} />)}</Loaded>
        </FormScreen>
    );
}

function NewDebt({ accounts }: { accounts: Account[] }) {
    const t = useTranslations("debts.person");
    const tMobile = useTranslations("mobile.error");
    const tToast = useTranslations("debts.toast");
    const { user } = useAuth();
    const { busy, error, save } = useWrite();
    const today = isoDate(new Date());
    const [direction, setDirection] = useState<PersonalDebt["direction"]>("lent");
    const [person, setPerson] = useState("");
    const [amount, setAmount] = useState("");
    const [currency, setCurrency] = useState<PersonalDebt["currency"]>(user?.currency ?? "TRY");
    const [opened, setOpened] = useState(today);
    const [due, setDue] = useState<string | null>(null);
    const [accountId, setAccountId] = useState(0);
    const [note, setNote] = useState("");
    const usable = accounts.filter((a) => a.currency === currency);

    // Eksik alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = { direction, person: person.trim(), amount: normalizeAmountInput(amount), currency, opened_on: opened, due_on: due, account_id: accountId || null, note: note.trim() || null };
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/personal-debts", { body, idempotencyKey }), done: tToast(direction), failed: tMobile("failed") });
    };

    return (
        <>
            <Segments label={t("direction")} value={direction} onChange={setDirection} options={[{ value: "lent", label: t("lent") }, { value: "borrowed", label: t("borrowed") }]} />
            <Field label={t("name")} value={person} onChangeText={setPerson} placeholder={t("namePlaceholder")} maxLength={80} autoComplete="off" />
            <Field label={t("amount")} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
            <Segments
                label={t("currency")}
                value={currency}
                onChange={(next) => {
                    setCurrency(next);
                    setAccountId(0);
                }}
                options={CURRENCIES.map((c) => ({ value: c, label: c }))}
            />
            <DateField label={t("date")} value={opened} onChange={setOpened} max={today} />
            <DueField value={due} onChange={setDue} min={opened} />
            <View style={{ gap: 6 }}>
                <Select label={`${t("account")} ${t("optional")}`} options={[{ value: 0, label: t("noAccount") }, ...usable.map((a) => ({ value: a.id, label: a.name }))]} value={accountId} onChange={setAccountId} />
                <Text size="small" tone="ink3">{t("accountHint")}</Text>
            </View>
            <Field label={`${t("note")} ${t("optional")}`} value={note} onChangeText={setNote} maxLength={120} autoComplete="off" />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function DueField({ value, onChange, min }: { value: string | null; onChange: (day: string | null) => void; min: string }) {
    const t = useTranslations("debts.person");
    return (
        <View style={{ gap: 6 }}>
            <DateField label={`${t("due")} ${t("optional")}`} value={value} onChange={onChange} onClear={() => onChange(null)} min={min} />
            <Text size="small" tone="ink3">{t("dueHint")}</Text>
        </View>
    );
}

function EditDebt({ debt }: { debt: PersonalDebt }) {
    const t = useTranslations("debts.person");
    const tMobile = useTranslations("mobile");
    const tToast = useTranslations("debts.toast");
    const tNav = useTranslations("common.nav");
    const { hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [person, setPerson] = useState(debt.person);
    const [due, setDue] = useState(debt.due_on);
    const [note, setNote] = useState(debt.note ?? "");

    const submit = () => {
        if (person.trim() === "") return setError(tMobile("form.titleRequired"));
        const body = { person: person.trim(), due_on: due, note: note.trim() || null };
        void save({ name: "save", send: () => request("PUT", `/personal-debts/${debt.id}`, { body }), done: tToast("updated"), failed: tMobile("error.failed") });
    };

    const remove = async () => {
        if (!(await confirm(t("confirmDelete"), { yes: t("delete"), no: tNav("close") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/personal-debts/${debt.id}`), done: tToast("deleted"), failed: tMobile("error.failed") }, () => router.dismissTo("/borclar"));
    };

    return (
        <>
            {hidden ? (
                <Text tone="ink2">{t("editHidden")}</Text>
            ) : (
                <>
                    <Field label={t("name")} value={person} onChangeText={setPerson} maxLength={80} autoComplete="off" />
                    <DueField value={due} onChange={setDue} min={debt.opened_on} />
                    <Field label={`${t("note")} ${t("optional")}`} value={note} onChangeText={setNote} maxLength={120} autoComplete="off" />
                    <Text size="small" tone="ink3">{t("editHint")}</Text>
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            {!hidden && <Button label={t("save")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />}
            <View style={{ gap: 6 }}>
                <Button variant="danger" label={t("delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
                <Text size="small" tone="ink3">{t("deleteHint")}</Text>
            </View>
        </>
    );
}
