import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, RecurringRule, SpendingPlan } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Select, Text } from "@/ui";
import { Checklist } from "@/ui/Checklist";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { addDays, amountText, isoDate } from "@/utils/format";
import { MAX_PLAN_DAYS, PLAN_SOURCES, incomeRules, planAccounts } from "@/utils/planning";

/** Sonraki gelir günü, güvenlik payı, birikim ve harcama yapılan hesaplar. */
export default function PlanSettingsScreen() {
    const { currency = "TRY" } = useLocalSearchParams<{ currency: string }>();
    const t = useTranslations("plan.settings");
    const form = useFormData(["spending-plan", currency], async (signal) => {
        const [plan, accounts, rules] = await Promise.all([
            getData<SpendingPlan>("/spending-plan", { currency }, signal),
            getData<Account[]>("/accounts", undefined, signal),
            getData<RecurringRule[]>("/recurring-rules", undefined, signal),
        ]);
        return { plan, accounts: planAccounts(accounts, currency), rules: incomeRules(rules, accounts, currency) };
    });
    return (
        <FormScreen title={t("title")}>
            <Loaded query={form}>{(data) => <PlanSettings {...data} />}</Loaded>
        </FormScreen>
    );
}

function PlanSettings({ plan, accounts, rules }: { plan: SpendingPlan; accounts: Account[]; rules: RecurringRule[] }) {
    const t = useTranslations("plan.settings");
    const tError = useTranslations("mobile.error");
    const { money, signed } = useFormat();
    const { locale, hidden } = usePreferences();
    const { busy, error, save } = useWrite();
    const { currency, settings } = plan;
    const tomorrow = addDays(isoDate(new Date()), 1);
    // Durdurulan ya da silinen gelir artık seçilemez.
    const ruleId = rules.some((r) => r.id === settings.recurring_rule_id) ? settings.recurring_rule_id : null;
    const [source, setSource] = useState(settings.source === "rule" && ruleId === null ? "auto" : settings.source);
    const [payday, setPayday] = useState(settings.payday !== null && settings.payday >= tomorrow ? settings.payday : null);
    const [rule, setRule] = useState(ruleId ?? rules[0]?.id ?? null);
    const [period, setPeriod] = useState(settings.period_days === null ? "" : String(settings.period_days));
    const [reserve, setReserve] = useState(amountText(settings.reserve, locale));
    const [savings, setSavings] = useState(amountText(settings.savings, locale));
    const [chosen, setChosen] = useState(settings.account_ids);

    const submit = () => {
        const body = {
            currency,
            source,
            payday: source === "date" ? payday : undefined,
            recurring_rule_id: source === "rule" ? rule : undefined,
            period_days: source === "period" ? period || null : undefined,
            // Gizlilik modunda alanlar görünmez: gönderilmeyen tutar değişmez.
            ...(hidden ? {} : { reserve: normalizeAmountInput(reserve) || null, savings: normalizeAmountInput(savings) || null }),
            account_ids: chosen,
        };
        void save({ name: "save", send: () => request("PUT", "/spending-plan/settings", { body }), done: t("saved"), failed: tError("failed") });
    };

    return (
        <>
            <Select label={t("source")} options={PLAN_SOURCES.filter((s) => s !== "rule" || rules.length > 0).map((s) => ({ value: s, label: t(`sources.${s}`) }))} value={source} onChange={setSource} />
            {source === "date" && <DateField label={t("payday")} value={payday} onChange={setPayday} min={tomorrow} max={addDays(tomorrow, MAX_PLAN_DAYS - 1)} />}
            {source === "rule" && <Select label={t("rule")} options={rules.map((r) => ({ value: r.id, label: r.description || r.category, detail: money(r.amount, r.currency) }))} value={rule} onChange={setRule} />}
            {source === "period" && <Field label={t("period")} hint={t("periodHint")} value={period} onChangeText={setPeriod} keyboardType="number-pad" maxLength={2} />}
            {hidden ? (
                <Text size="small" tone="ink3">{t("maskedNote")}</Text>
            ) : (
                <>
                    <Field label={t("reserve", { currency })} hint={t("reserveHint")} value={reserve} onChangeText={setReserve} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />
                    <Field label={t("savings", { currency })} hint={t("savingsHint")} value={savings} onChangeText={setSavings} placeholder={amountText("0.00", locale)} keyboardType="decimal-pad" />
                </>
            )}
            {accounts.length > 0 && <Checklist label={t("accounts")} hint={t("accountsHint")} items={accounts.map((a) => ({ value: a.id, label: a.name, detail: signed(a.balance, a.currency) }))} chosen={chosen} onChange={setChosen} />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
