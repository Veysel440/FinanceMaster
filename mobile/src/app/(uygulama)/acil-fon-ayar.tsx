import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Account, EmergencyFund, Portfolio } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Text } from "@/ui";
import { Checklist } from "@/ui/Checklist";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";
import { planAccounts } from "@/utils/planning";

/** Hedef ay sayısı, elle girilen tutarlar, fonun durduğu hesaplar ve fona sayılan varlıklar. */
export default function FundSettingsScreen() {
    const { currency = "TRY" } = useLocalSearchParams<{ currency: string }>();
    const t = useTranslations("fund");
    const form = useFormData(["emergency-fund", currency], async (signal) => {
        const [fund, accounts, portfolio] = await Promise.all([
            getData<EmergencyFund>("/emergency-fund", { currency }, signal),
            getData<Account[]>("/accounts", undefined, signal),
            // Portföyün değeri TL'dir: varlıklar yalnızca TL fona sayılır.
            currency === "TRY" ? getData<Portfolio>("/portfolio", undefined, signal) : null,
        ]);
        return { fund, accounts: planAccounts(accounts, currency), assets: portfolio?.assets ?? [] };
    });
    return (
        <FormScreen title={t("settings.title")}>
            <Loaded query={form}>{(data) => <FundSettings {...data} />}</Loaded>
        </FormScreen>
    );
}

function FundSettings({ fund, accounts, assets }: { fund: EmergencyFund; accounts: Account[]; assets: Portfolio["assets"] }) {
    const t = useTranslations("fund");
    const tPlan = useTranslations("plan.settings");
    const tSymbol = useTranslations("rates.symbols");
    const tError = useTranslations("mobile.error");
    const { money, signed } = useFormat();
    const { locale, hidden } = usePreferences();
    const { busy, error, save } = useWrite();
    const { currency, settings } = fund;
    const [months, setMonths] = useState(String(settings.target_months));
    const [expense, setExpense] = useState(amountText(settings.monthly_expense, locale));
    const [monthly, setMonthly] = useState(amountText(settings.monthly_contribution, locale));
    const [other, setOther] = useState(amountText(settings.other_savings, locale));
    const [chosen, setChosen] = useState(settings.account_ids);
    // Elde kalmayan varlık listede görünmez, seçili de kalmaz.
    const [counted, setCounted] = useState<string[]>(settings.assets.filter((s) => assets.some((a) => a.symbol === s)));

    const submit = () => {
        const amount = (text: string) => normalizeAmountInput(text) || null;
        const body = {
            currency,
            target_months: months,
            // Gizlilik modunda alanlar görünmez: gönderilmeyen tutar değişmez.
            ...(hidden ? {} : { monthly_expense: amount(expense), monthly_contribution: amount(monthly), other_savings: amount(other) }),
            account_ids: chosen,
            assets: counted,
        };
        void save({ name: "save", send: () => request("PUT", "/emergency-fund/settings", { body }), done: t("settings.saved"), failed: tError("failed") });
    };

    const placeholder = amountText("0.00", locale);
    return (
        <>
            <Field label={t("settings.months")} hint={t("settings.monthsHint")} value={months} onChangeText={setMonths} keyboardType="number-pad" maxLength={2} />
            {hidden ? (
                <Text size="small" tone="ink3">{tPlan("maskedNote")}</Text>
            ) : (
                <>
                    <Field label={t("settings.expense", { currency })} hint={t("settings.expenseHint")} value={expense} onChangeText={setExpense} placeholder={placeholder} keyboardType="decimal-pad" />
                    <Field label={t("settings.monthly", { currency })} hint={t("settings.monthlyHint")} value={monthly} onChangeText={setMonthly} placeholder={placeholder} keyboardType="decimal-pad" />
                    <Field label={t("settings.other", { currency })} hint={t("settings.otherHint")} value={other} onChangeText={setOther} placeholder={placeholder} keyboardType="decimal-pad" />
                </>
            )}
            {accounts.length > 0 && <Checklist label={t("settings.accounts")} hint={t("settings.accountsHint")} items={accounts.map((a) => ({ value: a.id, label: a.name, detail: signed(a.balance, a.currency) }))} chosen={chosen} onChange={setChosen} />}
            {assets.length > 0 && <Checklist label={t("settings.assets")} hint={t("settings.assetsHint")} items={assets.map((a) => ({ value: a.symbol as string, label: tSymbol(a.symbol), detail: `≈ ${money(a.value, "TRY")}` }))} chosen={counted} onChange={setCounted} />}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={tPlan("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
