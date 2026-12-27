import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { Platform, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Account } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { ACCOUNT_TYPES, accountBody, type AccountFields } from "@/utils/account";
import { amountText } from "@/utils/format";

const TYPES = Object.keys(ACCOUNT_TYPES) as Account["type"][];
const CURRENCIES = ["TRY", "USD", "EUR"] as const;
const DUE_SHIFTS = ["none", "after"] as const;
/** iOS'un ondalık klavyesinde eksi işareti yoktur; kart borcu eksi yazılır. */
const SIGNED_KEYBOARD = Platform.OS === "ios" ? "numbers-and-punctuation" : "numeric";

/** Yeni hesap ya da kart; `id` verilirse düzeltme ve kaldırma. `type`, seçili gelen türdür. */
export default function AccountFormScreen() {
    const { id, type } = useLocalSearchParams<{ id?: string; type?: string }>();
    const t = useTranslations("accounts.accountForm");
    const form = useFormData(["account", id ?? "new"], async (signal) => (id ? getData<Account>(`/accounts/${encodeURIComponent(id)}`, undefined, signal) : null));
    return (
        <FormScreen title={t(id ? "editTitle" : "createTitle")}>
            <Loaded query={form}>{(account) => <AccountForm account={account} startType={TYPES.find((k) => k === type) ?? "bank"} />}</Loaded>
        </FormScreen>
    );
}

function AccountForm({ account, startType }: { account: Account | null; startType: Account["type"] }) {
    const t = useTranslations("accounts");
    const tMobile = useTranslations("mobile.form");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [form, setForm] = useState<AccountFields>(() => ({
        name: account?.name ?? "",
        type: account?.type ?? startType,
        currency: account?.currency ?? user?.currency ?? "TRY",
        opening_balance: amountText(account?.opening_balance, locale),
        card_last_four: account?.card_last_four ?? "",
        statement_day: String(account?.statement_day ?? ""),
        payment_due_days: String(account?.payment_due_days ?? 10),
        due_shift: account?.due_shift ?? "none",
        credit_limit: amountText(account?.credit_limit, locale),
    }));
    const set = <K extends keyof AccountFields>(key: K) => (value: AccountFields[K]) => setForm((old) => ({ ...old, [key]: value }));

    const submit = () => {
        if (form.name.trim() === "") return setError(tMobile("titleRequired"));
        const body = accountBody(form, account === null);
        void save(
            account
                ? { name: "save", send: () => request("PUT", `/accounts/${account.id}`, { body }), done: t("toast.accountUpdated"), failed: t("toast.accountUpdateFailed") }
                : { name: "save", send: (idempotencyKey) => request("POST", "/accounts", { body, idempotencyKey }), done: t("toast.accountCreated"), failed: t("toast.accountCreateFailed") },
        );
    };

    const remove = async () => {
        if (account === null || !(await confirm(t("toast.confirmRemoveAccount", { name: account.name }), { yes: t("balances.remove"), no: t("accountForm.cancel") }))) return;
        // Silindi mi arşivlendi mi, sunucu söyler.
        await save({ name: "remove", send: () => request<{ message: string }>("DELETE", `/accounts/${account.id}`), done: ({ message }) => message, failed: t("toast.accountRemoveFailed") });
    };

    return (
        <>
            <Field label={t("accountForm.name")} value={form.name} onChangeText={set("name")} placeholder={t("accountForm.namePlaceholder")} maxLength={60} />
            <Select label={t("accountForm.type")} options={TYPES.map((type) => ({ value: type, label: t(`types.${ACCOUNT_TYPES[type]}`) }))} value={form.type} onChange={set("type")} />
            <View style={{ gap: 6 }}>
                <Text size="small" tone="ink2" font="strong">{t("accountForm.currency")}</Text>
                {account ? (
                    <>
                        <Text>{account.currency}</Text>
                        <Text size="small" tone="ink3">{t("accountForm.currencyLocked")}</Text>
                    </>
                ) : (
                    <Segments label={t("accountForm.currency")} value={form.currency} onChange={set("currency")} options={CURRENCIES.map((c) => ({ value: c, label: c }))} />
                )}
            </View>
            <Field label={t("accountForm.openingBalance")} hint={t("accountForm.openingBalanceHint")} value={form.opening_balance} onChangeText={set("opening_balance")} placeholder={amountText("0.00", locale)} keyboardType={SIGNED_KEYBOARD} />
            <Field label={t("accountForm.cardLastFour")} hint={t("accountForm.cardLastFourHint")} value={form.card_last_four} onChangeText={set("card_last_four")} placeholder="1234" keyboardType="number-pad" maxLength={4} autoComplete="off" />
            {form.type === "credit_card" && (
                <>
                    <Text size="title" font="serif" accessibilityRole="header">{t("accountForm.cardTitle")}</Text>
                    <Field label={t("accountForm.statementDay")} value={form.statement_day} onChangeText={set("statement_day")} placeholder="15" keyboardType="number-pad" maxLength={2} />
                    <Field label={t("accountForm.paymentDueDays")} hint={t("accountForm.statementDayHint")} value={form.payment_due_days} onChangeText={set("payment_due_days")} keyboardType="number-pad" maxLength={2} />
                    <Select label={t("accountForm.dueShift")} options={DUE_SHIFTS.map((shift) => ({ value: shift, label: t(`accountForm.dueShiftOptions.${shift}`) }))} value={form.due_shift} onChange={set("due_shift")} />
                    <Field label={t("accountForm.creditLimit")} value={form.credit_limit} onChangeText={set("credit_limit")} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("accountForm.saving") : t(account ? "accountForm.save" : "accountForm.create")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {account && !account.archived && <Button variant="danger" label={t("balances.remove")} busy={busy === "remove"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
