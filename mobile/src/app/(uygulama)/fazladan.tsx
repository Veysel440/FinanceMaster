import { useMutation } from "@tanstack/react-query";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { getData, request } from "@/api/client";
import type { Loan, LoanPayoff } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, LinkButton, Loaded, Notice, Segments, Sheet, Tag, Text, useErrorText } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { Method } from "@/ui/Method";
import { useFormData } from "@/ui/useFormData";
import { amountText } from "@/utils/format";

type Extra = { currency: Loan["currency"] | null; monthly: string; once: string };

/** "Fazladan ödersem?" (ADR 0043): kredilere fazladan ödemenin bitişe ve faize etkisi. Hiçbir şey kaydedilmez. */
export default function PayoffScreen() {
    const t = useTranslations("debts.payoff");
    const tMobile = useTranslations("mobile");
    const errorText = useErrorText();
    const [extra, setExtra] = useState<Extra>({ currency: null, monthly: "", once: "" });
    const [missing, setMissing] = useState(false);
    const loans = useFormData(["payoff"], async (signal) => (await getData<Loan[]>("/loans", undefined, signal)).filter((l) => l.status === "open"));
    const currencies = [...new Set((loans.data ?? []).map((l) => l.currency))];
    const currency = extra.currency ?? currencies[0];
    const payoff = useMutation({
        mutationFn: async () => {
            const body = { currency, monthly: normalizeAmountInput(extra.monthly) || null, once: normalizeAmountInput(extra.once) || null };
            return (await request<{ data: LoanPayoff }>("POST", "/loans/payoff", { body })).data;
        },
    });
    const submit = () => {
        const empty = extra.monthly.trim() + extra.once.trim() === "";
        setMissing(empty);
        if (!empty) payoff.mutate();
    };
    const error = missing ? t("needAmount") : payoff.isError ? errorText(payoff.error, tMobile("error.failed")) : null;

    return (
        // Anahtar değişince sonuç sayfanın başından açılır.
        <FormScreen key={payoff.data ? "result" : "form"} title={t("title")}>
            {payoff.data ? (
                <Result payoff={payoff.data} onAgain={payoff.reset} />
            ) : (
                <>
                    <Text tone="ink2">{t("note")}</Text>
                    <Loaded query={loans}>
                        {(list) => (list.length === 0 ? <Notice tone="accent">{t("noLoans")}</Notice> : <ExtraForm currencies={currencies} value={{ ...extra, currency }} onChange={setExtra} error={error} busy={payoff.isPending} onSubmit={submit} />)}
                    </Loaded>
                </>
            )}
        </FormScreen>
    );
}

function ExtraForm({ currencies, value, onChange, error, busy, onSubmit }: { currencies: Loan["currency"][]; value: Extra; onChange: (value: Extra) => void; error: string | null; busy: boolean; onSubmit: () => void }) {
    const t = useTranslations("debts");
    const { locale } = usePreferences();
    const placeholder = amountText("0.00", locale);
    const label = (key: "monthly" | "once") => `${t(`payoff.${key}`)} (${value.currency})`;
    return (
        <>
            {currencies.length > 1 && value.currency && <Segments label={t("person.currency")} value={value.currency} onChange={(currency) => onChange({ ...value, currency })} options={currencies.map((c) => ({ value: c, label: c }))} />}
            <Field label={label("monthly")} hint={t("payoff.startText")} value={value.monthly} onChangeText={(monthly) => onChange({ ...value, monthly })} placeholder={placeholder} keyboardType="decimal-pad" autoFocus />
            <Field label={label("once")} value={value.once} onChangeText={(once) => onChange({ ...value, once })} placeholder={placeholder} keyboardType="decimal-pad" />
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("payoff.submit")} busy={busy} onPress={onSubmit} />
        </>
    );
}

function Result({ payoff: { base, best, currency, plans }, onAgain }: { payoff: LoanPayoff; onAgain: () => void }) {
    const t = useTranslations("debts.payoff");
    const tMobile = useTranslations("mobile.payoff");
    const { money, month } = useFormat();
    const single = plans.length === 1;
    return (
        <>
            {plans.map((plan) => (
                <Sheet key={plan.order} title={t(single ? "extra" : plan.order)} aside={!single && plan.order === best && <Tag tone="accent">{t("best")}</Tag>}>
                    <View style={{ padding: 16, gap: 6 }}>
                        <Text size="title" font="serif">{t("saved", { amount: money(plan.interest_saved, currency) })}</Text>
                        <Text tone="ink2">
                            {plan.months_saved > 0 ? t("sooner", { count: plan.months_saved }) : t("sameMonth")}. {t("ends", { date: month(plan.ends_on), interest: money(plan.interest, currency) })}
                        </Text>
                        {!single && <Text size="small" tone="ink2">{t(`${plan.order}Why`)}</Text>}
                    </View>
                    {!single && (
                        <>
                            <Text size="small" font="strong" tone="ink2" accessibilityRole="header" style={{ paddingHorizontal: 16 }}>{t("order")}</Text>
                            {plan.loans.map((loan, i) => <Line key={loan.id} label={`${i + 1}. ${loan.name}`} last={i === plan.loans.length - 1}><Text>{month(loan.ends_on)}</Text></Line>)}
                        </>
                    )}
                </Sheet>
            ))}
            <Text tone="ink2"><Text font="strong">{t("now")}:</Text> {t("nowText", { date: month(base.ends_on), interest: money(base.interest, currency) })}</Text>
            <LinkButton label={tMobile("again")} onPress={onAgain} />
            <Method paragraphs={[...(single ? [] : [t("methodRoll")]), t("methodBank"), t("methodAdvice")]} />
        </>
    );
}
