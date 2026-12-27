import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, Category, Loan, NetWorthItem } from "@/api/types";
import { Button, Field, LinkButton, Loaded, Notice, Select, Text, Toggle } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";

/** Listede "yok" seçeneğinin değeri. */
const NONE = 0;

type FormData = { loan: Loan | null; accounts: Account[]; categories: Category[]; items: NetWorthItem[] };

/** Yeni kredi ya da `id` verilirse adı, hesabı ve faiz kategorisi. */
export default function LoanFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("debts.loan");
    const form = useFormData<FormData>(["loan", id ?? "new"], async (signal) => {
        const [loan, accounts, categories, items] = await Promise.all([
            id ? getData<Loan>(`/loans/${encodeURIComponent(id)}`, undefined, signal) : null,
            getData<Account[]>("/accounts", undefined, signal),
            getData<Category[]>("/categories", undefined, signal),
            id ? [] : getData<NetWorthItem[]>("/net-worth/items", undefined, signal),
        ]);
        return { loan, accounts: accounts.filter((a) => a.type !== "credit_card"), categories, items: items.filter((i) => i.is_debt && i.closed_on === null) };
    });
    return (
        <FormScreen title={t(id ? "edit" : "title")}>
            <Loaded query={form}>{(data) => (data.loan ? <EditLoan {...data} loan={data.loan} /> : <NewLoan {...data} />)}</Loaded>
        </FormScreen>
    );
}

const accountOption = (a: Account) => ({ value: a.id, label: a.name, detail: a.currency });
const categoryOption = (c: Category) => ({ value: c.id, label: c.name });

function NewLoan({ accounts, categories, items }: FormData) {
    const t = useTranslations("debts");
    const tMobile = useTranslations("mobile");
    const { busy, error, save } = useWrite();
    const today = isoDate(new Date());
    const [name, setName] = useState("");
    const [amount, setAmount] = useState("");
    const [installment, setInstallment] = useState("");
    const [count, setCount] = useState("");
    const [firstDue, setFirstDue] = useState<string | null>(null);
    const [accountId, setAccountId] = useState<number | null>(accounts[0]?.id ?? null);
    const [categoryId, setCategoryId] = useState(NONE);
    const [more, setMore] = useState(items.length > 0);
    const [replaces, setReplaces] = useState(NONE);
    const [postPast, setPostPast] = useState(false);
    const [deposit, setDeposit] = useState(NONE);
    const [opened, setOpened] = useState<string | null>(null);
    const interest = t("loan.interestCategory");

    // Eksik alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = {
            name: name.trim(),
            amount: normalizeAmountInput(amount),
            installment: normalizeAmountInput(installment),
            installment_count: count.trim(),
            first_due_on: firstDue,
            account_id: accountId,
            category_id: categoryId || null,
            replaces_id: replaces || null,
            post_past: postPast,
            deposit_account_id: deposit || null,
            opened_on: opened,
        };
        void save({ name: "save", send: (idempotencyKey) => request("POST", "/loans", { body, idempotencyKey }), done: t("toast.loan"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Text tone="ink2">{t("loan.intro")}</Text>
            <Field label={t("loan.name")} value={name} onChangeText={setName} placeholder={t("loan.namePlaceholder")} maxLength={80} />
            <Field label={t("loan.amount")} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
            <View style={{ gap: 6 }}>
                <Field label={t("loan.installment")} value={installment} onChangeText={setInstallment} placeholder="0,00" keyboardType="decimal-pad" />
                <Text size="small" tone="ink3">{t("loan.installmentHint")}</Text>
            </View>
            <Field label={t("loan.count")} value={count} onChangeText={setCount} placeholder="36" keyboardType="number-pad" maxLength={3} />
            <DateField label={t("loan.firstDue")} value={firstDue} onChange={setFirstDue} />
            <Select label={t("loan.account")} options={accounts.map(accountOption)} value={accountId} onChange={setAccountId} />
            <Select label={t("loan.category")} options={[{ value: NONE, label: t("loan.newCategory", { name: interest }) }, ...categories.filter((c) => c.name !== interest).map(categoryOption)]} value={categoryId} onChange={setCategoryId} />
            {!more && <LinkButton label={t("loan.more")} onPress={() => setMore(true)} />}
            {more && (
                <>
                    {items.length > 0 && (
                        <View style={{ gap: 6 }}>
                            <Select label={t("loan.replaces")} options={[{ value: NONE, label: t("loan.noReplaces") }, ...items.map((i) => ({ value: i.id, label: i.name, detail: i.currency }))]} value={replaces} onChange={setReplaces} />
                            <Text size="small" tone="ink3">{t("loan.replacesHint")}</Text>
                        </View>
                    )}
                    <Toggle label={t("loan.postPast")} hint={t("loan.postPastHint")} value={postPast} onChange={setPostPast} />
                    <View style={{ gap: 6 }}>
                        <Select label={t("loan.deposit")} options={[{ value: NONE, label: t("loan.noDeposit") }, ...accounts.map(accountOption)]} value={deposit} onChange={setDeposit} />
                        <Text size="small" tone="ink3">{t("loan.depositHint")}</Text>
                    </View>
                    <View style={{ gap: 6 }}>
                        <DateField label={`${t("loan.opened")} ${t("person.optional")}`} value={opened} onChange={setOpened} onClear={() => setOpened(null)} max={today} />
                        <Text size="small" tone="ink3">{t("loan.openedHint")}</Text>
                    </View>
                </>
            )}
            <Text size="small" tone="ink3">{t("loan.whatPost")} {t("loan.whatPlan")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("loan.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function EditLoan({ loan, accounts, categories }: FormData & { loan: Loan }) {
    const t = useTranslations("debts");
    const tMobile = useTranslations("mobile");
    const tNav = useTranslations("common.nav");
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(loan.name);
    const [accountId, setAccountId] = useState<number | null>(loan.account_id);
    const [categoryId, setCategoryId] = useState<number | null>(loan.category_id);

    const submit = () => {
        if (name.trim() === "") return setError(tMobile("form.titleRequired"));
        const body = { name: name.trim(), account_id: accountId, category_id: categoryId };
        void save({ name: "save", send: () => request("PUT", `/loans/${loan.id}`, { body }), done: t("toast.updated"), failed: tMobile("error.failed") });
    };

    const remove = async () => {
        if (!(await confirm(t("loan.confirmDelete", { name: loan.name }), { yes: t("loan.delete"), no: tNav("close") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/loans/${loan.id}`), done: t("toast.loanDeleted"), failed: tMobile("error.failed") }, () => router.dismissTo("/borclar"));
    };

    return (
        <>
            <Field label={t("loan.name")} value={name} onChangeText={setName} maxLength={80} />
            {/* Bağlı hesap arşivdeyse listede yoktur; adı yine de görünür. */}
            <Select label={t("loan.account")} placeholder={loan.account ?? undefined} options={accounts.filter((a) => a.currency === loan.currency).map(accountOption)} value={accountId} onChange={setAccountId} />
            <Select label={t("loan.category")} placeholder={loan.category ?? undefined} options={categories.map(categoryOption)} value={categoryId} onChange={setCategoryId} />
            <Text size="small" tone="ink3">{t("loan.editHint")}</Text>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("loan.save")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            <View style={{ gap: 6 }}>
                <Button variant="danger" label={t("loan.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
                <Text size="small" tone="ink3">{t("loan.deleteHint")}</Text>
            </View>
        </>
    );
}
