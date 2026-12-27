import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { getData, request } from "@/api/client";
import type { Account, RecurringRule, Scenario, ScenarioChange } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useRuleOptions } from "@/ui/useRules";
import { useWrite } from "@/ui/useWrite";
import { amountText, isoDate } from "@/utils/format";
import { KIND_FIELDS, KINDS, type ChangeKind } from "@/utils/scenario";

type FormData = { scenario: Scenario; accounts: Account[]; rules: RecurringRule[]; change: ScenarioChange | null };

/** Senaryoya değişiklik ekleme; `change` verilirse var olanın düzeltilmesi. */
export default function ScenarioChangeScreen() {
    const { id = "", change } = useLocalSearchParams<{ id: string; change?: string }>();
    const t = useTranslations("scenarios.change");
    const form = useFormData(["scenario-change", id, change ?? "new"], async (signal): Promise<FormData> => {
        const [scenario, accounts, rules] = await Promise.all([
            getData<Scenario>(`/scenarios/${encodeURIComponent(id)}`, undefined, signal),
            getData<Account[]>("/accounts", undefined, signal),
            getData<RecurringRule[]>("/recurring-rules", undefined, signal),
        ]);
        return { scenario, accounts, rules, change: scenario.changes.find((c) => String(c.id) === change) ?? null };
    });
    return (
        <FormScreen title={t(change ? "editTitle" : "createTitle")}>
            <Loaded query={form}>{(data) => <ChangeForm {...data} />}</Loaded>
        </FormScreen>
    );
}

function ChangeForm({ scenario, accounts, rules, change }: FormData) {
    const t = useTranslations("scenarios");
    const tLedger = useTranslations("transactions.form");
    const tMobile = useTranslations("mobile");
    const { locale } = usePreferences();
    const ruleOptions = useRuleOptions();
    const { busy, error, setError, save } = useWrite();
    const today = isoDate(new Date());
    const [kind, setKind] = useState<ChangeKind>(change?.kind ?? "once_out");
    const [ruleId, setRuleId] = useState(change?.recurring_rule_id ?? null);
    const [amount, setAmount] = useState(amountText(change?.amount, locale));
    const [direction, setDirection] = useState<"up" | "down">(change?.direction ?? "up");
    const [percent, setPercent] = useState(change?.percent ? String(change.percent) : "");
    const [starts, setStarts] = useState(change?.starts_on ?? today);
    const [months, setMonths] = useState(change?.months ? String(change.months) : "");
    const [label, setLabel] = useState(change?.label ?? "");

    const fields = KIND_FIELDS[kind];
    const options = ruleOptions(rules, accounts, scenario.currency, change?.recurring_rule_id);
    const submit = () => {
        const typed = normalizeAmountInput(amount);
        if (fields.includes("amount") && typed === "") return setError(tMobile("form.amountRequired"));
        const body = {
            kind,
            label: label.trim() || null,
            starts_on: starts,
            ...(fields.includes("rule") && { recurring_rule_id: ruleId }),
            ...(fields.includes("amount") && { amount: typed }),
            ...(fields.includes("percent") && { direction, percent: percent.trim() }),
            ...(fields.includes("months") && { months: months.trim() || null }),
        };
        const path = `/scenarios/${scenario.id}/changes`;
        void save({
            name: "save",
            send: (idempotencyKey) => (change ? request("PUT", `${path}/${change.id}`, { body }) : request("POST", path, { body, idempotencyKey })),
            done: t(change ? "toast.changeUpdated" : "toast.changeAdded"),
            failed: tMobile("error.failed"),
        });
    };
    const remove = async () => {
        const name = change?.label || options.find((o) => o.value === change?.recurring_rule_id)?.label || t(`change.kinds.${kind}`);
        if (change === null || !(await confirm(t("change.confirmDelete", { name }), { yes: t("change.delete"), no: t("change.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/scenarios/${scenario.id}/changes/${change.id}`), done: t("toast.changeDeleted"), failed: tMobile("error.failed") });
    };

    return (
        <>
            <Select label={t("change.kind")} options={KINDS.map((value) => ({ value, label: t(`change.kinds.${value}`) }))} value={kind} onChange={setKind} />
            {fields.includes("rule") &&
                (options.length === 0 ? (
                    <Notice tone="accent">{t("change.ruleNone")}</Notice>
                ) : (
                    <Select label={t("change.rule")} placeholder={t("change.rulePlaceholder")} options={options} value={ruleId} onChange={setRuleId} />
                ))}
            {fields.includes("amount") && (
                <View style={{ gap: 6 }}>
                    <Field label={tLedger("amount", { currency: scenario.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
                    <Text size="small" tone="ink3">{t("change.amountHint", { currency: scenario.currency })}</Text>
                </View>
            )}
            {fields.includes("percent") && (
                <>
                    <Segments label={t("change.direction")} value={direction} onChange={setDirection} options={(["up", "down"] as const).map((value) => ({ value, label: t(`change.${value}`) }))} />
                    <Field label={t("change.percent")} value={percent} onChangeText={setPercent} keyboardType="number-pad" maxLength={3} />
                </>
            )}
            <DateField label={t("change.startsOn")} value={starts} onChange={setStarts} min={starts < today ? starts : today} max={`${shiftMonth(today.slice(0, 7), 24)}${today.slice(7)}`} />
            {fields.includes("months") && (
                <View style={{ gap: 6 }}>
                    <Field label={t("change.months")} value={months} onChangeText={setMonths} keyboardType="number-pad" maxLength={3} />
                    <Text size="small" tone="ink3">{t("change.monthsHint")}</Text>
                </View>
            )}
            <Field label={t("change.labelOptional")} value={label} onChangeText={setLabel} placeholder={t("change.labelPlaceholder")} maxLength={120} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(change ? "change.save" : "change.submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {change && <Button variant="danger" label={t("change.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />}
        </>
    );
}
