import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Budget, BudgetPeriod, Category } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { MonthNav } from "@/ui/MonthNav";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { copyableBudgets } from "@/utils/budgetPeriod";
import { amountText } from "@/utils/format";

/** Yeni bütçe ya da `id` verilirse var olanın düzeltilmesi. */
export default function BudgetScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("budgets.form");
    const form = useFormData(["budget", id ?? "new"], async (signal) => {
        const [categories, budget, budgets, period] = await Promise.all([
            getData<Category[]>("/categories", undefined, signal),
            id ? getData<Budget>(`/budgets/${encodeURIComponent(id)}`, undefined, signal) : null,
            id ? [] : getData<Budget[]>("/budgets", undefined, signal),
            getData<BudgetPeriod>("/budget-periods/current", undefined, signal),
        ]);
        return { categories, budget, budgets, period };
    });
    return (
        <FormScreen title={id ? t("titleEdit") : t("titleNew")}>
            <Loaded query={form}>{(data) => <BudgetForm key={data.budget?.id ?? "new"} {...data} />}</Loaded>
        </FormScreen>
    );
}

function BudgetForm({ categories, budget, budgets, period }: { categories: Category[]; budget: Budget | null; budgets: Budget[]; period: BudgetPeriod }) {
    const t = useTranslations("budgets");
    const tRollover = useTranslations("budgetRules.rollover");
    const tMobile = useTranslations("mobile.form");
    const tCopy = useTranslations("web.budgets");
    const tPeriod = useTranslations("budgetRules.period");
    const tError = useTranslations("mobile.error");
    const { user } = useAuth();
    const { locale } = usePreferences();
    const { busy, error, setError, save } = useWrite();
    const [categoryId, setCategoryId] = useState<number | null>(budget?.category_id ?? null);
    const [amount, setAmount] = useState(amountText(budget?.amount, locale));
    const [month, setMonth] = useState((budget?.month ?? period.month).slice(0, 7));
    // Yeni bütçe kullanıcının biriminde açılır; düzenlenen bütçe kendi biriminde kalır.
    const currency = budget?.currency ?? user?.currency ?? "TRY";

    const copyable = budget ? 0 : copyableBudgets(budgets, month);

    const submit = () => {
        if (categoryId === null) return setError(tMobile("categoryRequired"));
        if (amount.trim() === "") return setError(tMobile("amountRequired"));
        const body = { category_id: categoryId, amount: normalizeAmountInput(amount), month };
        void save(
            budget
                ? { name: "save", send: () => request("PUT", `/budgets/${budget.id}`, { body }), done: t("toast.updated"), failed: t("toast.updateFailed") }
                : { name: "save", send: () => request("POST", "/budgets", { body }), done: t("toast.created"), failed: t("toast.createFailed") },
        );
    };

    const copy = () =>
        save({ name: "copy", send: () => request<{ message: string }>("POST", "/budgets/copy", { body: { month } }), done: ({ message }) => message, failed: tError("failed") });

    const remove = async () => {
        if (budget === null || !(await confirm(t("toast.deleteConfirm"), { yes: t("list.delete"), no: t("form.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/budgets/${budget.id}`), done: t("toast.deleted"), failed: t("toast.deleteFailed") });
    };

    return (
        <>
            <Select label={t("form.category")} placeholder={t("form.categoryPlaceholder")} options={categories.map((c) => ({ value: c.id, label: c.name }))} value={categoryId} onChange={setCategoryId} />
            <Field label={t("form.amount", { currency })} value={amount} onChangeText={setAmount} placeholder={t("form.amountPlaceholder")} keyboardType="decimal-pad" />
            <View style={{ gap: 6 }}>
                <Text size="small" tone="ink2" font="strong">{t("form.month")}</Text>
                <MonthNav month={month} onChange={setMonth} />
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <Button label={busy === "save" ? t("form.saving") : budget ? t("form.update") : t("form.create")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {copyable > 0 && <Button variant="quiet" label={period.move_range === null ? tCopy("copy", { count: copyable }) : tPeriod("copy", { count: copyable })} busy={busy === "copy"} disabled={busy !== null} onPress={() => void copy()} />}
            {budget && <Button variant="quiet" label={tRollover("title", { name: budget.category ?? t("list.budgetFallback") })} disabled={busy !== null} onPress={() => router.push({ pathname: "/butce-devir", params: { id: budget.id } })} />}
            {budget && <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
