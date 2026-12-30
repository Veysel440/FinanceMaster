import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Budget, BudgetRollover } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { MonthNav } from "@/ui/MonthNav";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

type Start = { budget: Budget; rule: BudgetRollover | undefined };

/** Bütçeden kalanın sonraki döneme geçmesi (ADR 0041). Kural kategorinin bütün aylarına uygulanır. */
export default function BudgetRolloverScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("budgetRules.rollover");
    const tList = useTranslations("budgets.list");
    const form = useFormData<Start>(["budget-rollover", id], async (signal) => {
        const [budget, rules] = await Promise.all([getData<Budget>(`/budgets/${encodeURIComponent(id)}`, undefined, signal), getData<BudgetRollover[]>("/budget-rollovers", undefined, signal)]);
        return { budget, rule: rules.find((r) => r.category_id === budget.category_id) };
    });
    return (
        <FormScreen title={t("title", { name: form.data?.budget.category ?? tList("budgetFallback") })}>
            <Loaded query={form}>{(data) => <RolloverForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function RolloverForm({ budget, rule }: Start) {
    const t = useTranslations("budgetRules.rollover");
    const tError = useTranslations("mobile.error");
    const { locale } = usePreferences();
    const { busy, error, save } = useWrite();
    const [mode, setMode] = useState<"none" | BudgetRollover["mode"]>(rule?.mode ?? "none");
    const [starts, setStarts] = useState(rule?.starts ?? budget.month);
    const [cap, setCap] = useState(amountText(rule?.cap, locale));

    const submit = () => {
        const url = `/budgets/${budget.id}/rollover`;
        const body = { mode, starts, cap: normalizeAmountInput(cap) || null };
        void save({
            name: "save",
            // Kural zaten yokken "geçmesin" seçilirse silinecek bir şey yoktur.
            send: async () => (mode !== "none" ? request("PUT", url, { body }) : rule && request("DELETE", url)),
            done: t("saved"),
            failed: tError("failed"),
        });
    };

    return (
        <>
            <Text tone="ink2">{t("note")}</Text>
            <Select label={t("mode")} options={(["none", "surplus", "both"] as const).map((value) => ({ value, label: t(`modes.${value}`) }))} value={mode} onChange={setMode} />
            {mode !== "none" && (
                <>
                    <View style={{ gap: 6 }}>
                        <Text size="small" tone="ink2" font="strong">{t("starts")}</Text>
                        <MonthNav month={starts} onChange={setStarts} />
                        <Text size="small" tone="ink3">{t("startsHint")}</Text>
                    </View>
                    <Field label={t("cap", { currency: budget.currency })} hint={t("capHint")} value={cap} onChangeText={setCap} placeholder="0,00" keyboardType="decimal-pad" />
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
