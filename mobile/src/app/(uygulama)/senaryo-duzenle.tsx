import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, RecurringRule, Scenario, ScenarioTemplate } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useRuleOptions } from "@/ui/useRules";
import { useWrite } from "@/ui/useWrite";
import { TEMPLATE_FIELDS, TEMPLATES } from "@/utils/scenario";

/** Listede "yok" seçeneğinin değeri. */
const NONE = 0;

/** Hazır bir sorudan yeni senaryo (`template` ve `rule` seçili gelir); `id` verilirse var olanı adlandırma, kopyalama ve silme. */
export default function ScenarioFormScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("scenarios.form");
    return <FormScreen title={t(id ? "rename" : "title")}>{id ? <Existing id={id} /> : <Create />}</FormScreen>;
}

function Create() {
    const form = useFormData(["scenario", "new"], async (signal) => {
        const [accounts, rules] = await Promise.all([getData<Account[]>("/accounts", undefined, signal), getData<RecurringRule[]>("/recurring-rules", undefined, signal)]);
        return { accounts, rules };
    });
    return <Loaded query={form}>{(data) => <CreateForm {...data} />}</Loaded>;
}

function CreateForm({ accounts, rules }: { accounts: Account[]; rules: RecurringRule[] }) {
    const start = useLocalSearchParams<{ template?: string; rule?: string }>();
    const startRule = rules.find((r) => r.id === Number(start.rule));
    const t = useTranslations("scenarios");
    const tLedger = useTranslations("transactions.form");
    const tMobile = useTranslations("mobile.error");
    const { user } = useAuth();
    const ruleOptions = useRuleOptions();
    const { busy, error, save } = useWrite();
    const currencies = [...new Set(accounts.map((a) => a.currency))].sort();
    const [template, setTemplate] = useState<ScenarioTemplate>(TEMPLATES.find((name) => name === start.template) ?? "purchase");
    const [currency, setCurrency] = useState(currencies.find((c) => c === (startRule?.currency ?? user?.currency)) ?? currencies[0]);
    const [ruleId, setRuleId] = useState(startRule?.id ?? NONE);
    const [amount, setAmount] = useState("");
    const [percent, setPercent] = useState("");
    const [months, setMonths] = useState("");
    const [name, setName] = useState("");
    if (currency === undefined) return <Notice tone="accent">{t("form.needAccount")}</Notice>;

    const fields = TEMPLATE_FIELDS[template];
    const options = ruleOptions(rules, accounts, currency).filter((r) => r.type === "expense");
    const submit = () => {
        const body = {
            template,
            currency,
            name: name.trim() || null,
            recurring_rule_id: fields.includes("rule") ? ruleId || null : null,
            amount: fields.includes("amount") ? normalizeAmountInput(amount) || null : null,
            percent: fields.includes("percent") ? percent.trim() || null : null,
            months: fields.includes("months") ? months.trim() || null : null,
        };
        let id = 0;
        void save(
            {
                name: "save",
                send: async (idempotencyKey) => {
                    id = (await request<{ data: Scenario }>("POST", "/scenarios", { body, idempotencyKey })).data.id;
                },
                done: t("toast.created"),
                failed: tMobile("failed"),
            },
            () => router.replace({ pathname: "/senaryo", params: { id } }),
        );
    };

    return (
        <>
            <View style={{ gap: 6 }}>
                <Select label={t("form.template")} options={TEMPLATES.map((value) => ({ value, label: t(`template.${value}.label`) }))} value={template} onChange={setTemplate} />
                <Text size="small" tone="ink3">{t("form.templateHint")}</Text>
            </View>
            {currencies.length > 1 && (
                <Select
                    label={t("form.currency")}
                    options={currencies.map((value) => ({ value, label: value }))}
                    value={currency}
                    onChange={(value) => {
                        setCurrency(value);
                        setRuleId(NONE);
                    }}
                />
            )}
            {fields.includes("rule") && (
                <View style={{ gap: 6 }}>
                    <Select label={t("change.rule")} options={[{ value: NONE, label: t("change.rulePlaceholder") }, ...options]} value={ruleId} onChange={setRuleId} />
                    <Text size="small" tone="ink3">{t("form.optionalHint")}</Text>
                </View>
            )}
            {fields.includes("amount") && (
                <View style={{ gap: 6 }}>
                    <Field label={tLedger("amount", { currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
                    <Text size="small" tone="ink3">{t("form.optionalHint")}</Text>
                </View>
            )}
            {fields.includes("percent") && (
                <View style={{ gap: 6 }}>
                    <Field label={t("change.percent")} value={percent} onChangeText={setPercent} keyboardType="number-pad" maxLength={3} />
                    <Text size="small" tone="ink3">{t("form.percentHint")}</Text>
                </View>
            )}
            {fields.includes("months") && (
                <View style={{ gap: 6 }}>
                    <Field label={t("change.months")} value={months} onChangeText={setMonths} keyboardType="number-pad" maxLength={3} />
                    <Text size="small" tone="ink3">{t("form.monthsHint")}</Text>
                </View>
            )}
            <Field label={t("form.name")} value={name} onChangeText={setName} maxLength={80} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.submit")} busy={busy !== null} onPress={submit} />
        </>
    );
}

function Existing({ id }: { id: string }) {
    const form = useFormData(["scenario", id], (signal) => getData<Scenario>(`/scenarios/${encodeURIComponent(id)}`, undefined, signal));
    return <Loaded query={form}>{(scenario) => <RenameForm scenario={scenario} />}</Loaded>;
}

function RenameForm({ scenario }: { scenario: Scenario }) {
    const t = useTranslations("scenarios");
    const tMobile = useTranslations("mobile");
    const { busy, error, setError, save } = useWrite();
    const [name, setName] = useState(scenario.name);

    const rename = () => {
        if (name.trim() === "") return setError(tMobile("form.titleRequired"));
        void save({ name: "save", send: () => request("PUT", `/scenarios/${scenario.id}`, { body: { name: name.trim() } }), done: t("toast.renamed"), failed: tMobile("error.failed") });
    };
    const copy = () => {
        let id = 0;
        void save(
            {
                name: "copy",
                send: async (idempotencyKey) => {
                    id = (await request<{ data: Scenario }>("POST", `/scenarios/${scenario.id}/copy`, { idempotencyKey })).data.id;
                },
                done: t("toast.copied"),
                failed: tMobile("error.failed"),
            },
            () => router.dismissTo({ pathname: "/senaryo", params: { id } }),
        );
    };
    const remove = async () => {
        if (!(await confirm(t("list.confirmDelete", { name: scenario.name }), { yes: t("list.delete"), no: t("change.cancel") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/scenarios/${scenario.id}`), done: t("toast.deleted"), failed: tMobile("error.failed") }, () => router.dismissTo("/senaryolar"));
    };

    return (
        <>
            <Field label={t("form.renameField")} value={name} onChangeText={setName} maxLength={80} />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("form.save")} busy={busy === "save"} disabled={busy !== null} onPress={rename} />
            <Button variant="quiet" label={t("list.copy")} busy={busy === "copy"} disabled={busy !== null} onPress={copy} />
            <Button variant="danger" label={t("list.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
        </>
    );
}
