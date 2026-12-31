import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Budget, BudgetRollover } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, Loaded, Notice, Select, Sheet, Text } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { MonthNav } from "@/ui/MonthNav";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";

/** İlk bakışta yeten dönem sayısı; web'dekiyle aynı. */
const SHOWN = 12;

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
            {budget.rollover && budget.rollover.steps.length > 0 && <Trail steps={budget.rollover.steps} currency={budget.currency} />}
        </>
    );
}

/** Bu dönemin devri nereden geldi: önceki dönemlerin sınırı, geleni ve harcananı. */
function Trail({ steps, currency }: { steps: NonNullable<Budget["rollover"]>["steps"]; currency: string }) {
    const t = useTranslations("budgetRules.rollover");
    const { month, signed } = useFormat();
    const shown = steps.slice(-SHOWN);
    return (
        <Sheet title={t("trail")} aside={<Text size="small" tone="ink3">{t("next")}</Text>}>
            {shown.map((step, i) => (
                <Line key={step.month} label={month(step.month)} last={i === shown.length - 1} hint={(["limit", "carried", "spent"] as const).map((key) => `${t(key)} ${signed(step[key], currency)}`).join(" · ")}>
                    <Text font="strong" tone={minorOf(step.next) < 0 ? "danger" : "ink"}>{signed(step.next, currency)}</Text>
                </Line>
            ))}
            {steps.length > SHOWN && <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingBottom: 12 }}>{t("older", { count: steps.length - SHOWN })}</Text>}
        </Sheet>
    );
}
