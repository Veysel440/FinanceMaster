import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, TermDeposit } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { DepositAccount } from "@/ui/DepositAccount";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { decimalInput } from "@/utils/assets";
import { CURRENCIES, depositAccounts, renewedUntil } from "@/utils/deposit";
import { addDays, amountText, isoDate, percentText } from "@/utils/format";

/** Vadeli hesap (ADR 0095, 0096): `id` verilirse düzeltme, `renew` verilirse vadesi dolan hesabı yenileme. */
export default function DepositFormScreen() {
    const { id, renew } = useLocalSearchParams<{ id?: string; renew?: string }>();
    const t = useTranslations("deposit");
    const from = id ?? renew;
    const form = useFormData(["term-deposit", from ?? "new", renew ? "renew" : "save"], async (signal) => {
        const [deposits, accounts] = await Promise.all([from ? getData<TermDeposit[]>("/term-deposits", undefined, signal) : [], getData<Account[]>("/accounts", { archived: 1 }, signal)]);
        return { item: deposits.find((d) => d.id === Number(from) && d.closed_on === null) ?? null, accounts };
    });
    return (
        <FormScreen title={t(id ? "form.titleEdit" : renew ? "form.titleRenew" : "form.titleNew")}>
            <Loaded query={form}>
                {({ item, accounts }) => (from && item === null ? <Notice tone="accent">{t("error.closed")}</Notice> : <DepositForm item={item} renewing={renew !== undefined} accounts={accounts} />)}
            </Loaded>
        </FormScreen>
    );
}

function DepositForm({ item, renewing, accounts }: { item: TermDeposit | null; renewing: boolean; accounts: Account[] }) {
    const t = useTranslations("deposit");
    const tMobile = useTranslations("mobile");
    const { locale, hidden } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const editing = item !== null && !renewing;
    const expected = item === null || hidden ? "" : amountText(item.total, locale);
    const [received, setReceived] = useState(expected);
    const [bank, setBank] = useState(item?.bank ?? "");
    const [currency, setCurrency] = useState<TermDeposit["currency"]>(item?.currency ?? "TRY");
    const [principal, setPrincipal] = useState(editing ? amountText(item.principal, locale) : expected);
    const [account, setAccount] = useState(item?.account_id ?? 0);
    const [rate, setRate] = useState(item ? percentText(item.rate, locale) : "");
    const [opened, setOpened] = useState(item === null ? today : renewing ? item.matures_on : item.opened_on);
    const [matures, setMatures] = useState<string | null>(item === null ? null : renewing ? renewedUntil(item) : item.matures_on);
    const [tax, setTax] = useState(item?.tax_rate ? percentText(item.tax_rate, locale) : "");
    const options = depositAccounts(accounts, currency, editing && currency === item.currency ? item.account_id : null);
    // Birim değişince ya da yenilerken bağlı hesap arşivdeyse seçim düşer.
    const chosen = options.some((a) => a.id === account) ? account : 0;

    const submit = () => {
        if (principal.trim() === "" || (renewing && received.trim() === "")) return setError(tMobile("form.amountRequired"));
        const percent = (text: string) => decimalInput(text.replace("%", ""), locale) || null;
        const body = { bank: bank.trim(), currency, principal: normalizeAmountInput(principal), rate: percent(rate), tax_rate: percent(tax), opened_on: opened, matures_on: matures, account_id: chosen || null };
        const failed = tMobile("error.failed");
        if (editing) return void save({ name: "save", send: () => request("PUT", `/term-deposits/${item.id}`, { body }), done: t("toast.updated"), failed });
        if (item !== null) return void save({ name: "save", send: (idempotencyKey) => request("POST", `/term-deposits/${item.id}/renew`, { body: { ...body, received: normalizeAmountInput(received) }, idempotencyKey }), done: t("toast.renewed"), failed });
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/term-deposits", { body, idempotencyKey }), done: t("toast.added"), failed });
    };
    const remove = async () => {
        if (item === null || !(await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/term-deposits/${item.id}`), done: t("toast.deleted"), failed: tMobile("error.failed") });
    };

    return (
        <>
            {item !== null && renewing && (
                <>
                    <Text tone="ink2">{t("form.renewNote", { bank: item.bank })}</Text>
                    <Field label={`${t("form.fields.received")} (${currency})`} hint={t("form.receivedHint")} value={received} onChangeText={setReceived} placeholder="0,00" keyboardType="decimal-pad" />
                </>
            )}
            <Field label={t("form.fields.bank")} value={bank} onChangeText={setBank} maxLength={60} autoComplete="off" />
            {!renewing && <Select label={t("form.fields.currency")} options={CURRENCIES.map((value) => ({ value, label: value }))} value={currency} onChange={setCurrency} />}
            <Field label={t(renewing ? "form.newPrincipal" : "form.fields.principal")} value={principal} onChangeText={setPrincipal} placeholder="0,00" keyboardType="decimal-pad" />
            <DepositAccount kind={renewing ? "through" : "from"} accounts={options} value={chosen} onChange={setAccount} />
            <Field label={t("form.fields.rate")} value={rate} onChangeText={setRate} keyboardType="decimal-pad" />
            <DateField label={t("form.fields.opened_on")} value={opened} onChange={setOpened} min={renewing ? item?.matures_on : "2000-01-01"} max={today} />
            <DateField label={t("form.fields.matures_on")} value={matures} onChange={setMatures} min={addDays(opened, 1)} />
            <Text size="small" tone="ink3">{t("form.maturesHint")}</Text>
            <Field label={t("form.fields.tax_rate")} hint={t("form.taxHint")} value={tax} onChangeText={setTax} keyboardType="decimal-pad" />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(editing ? "form.save" : renewing ? "form.renew" : "form.add")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {editing && <Button variant="danger" label={t("delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
