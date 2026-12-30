import { useMutation } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { CardOverview, CardPayoff, CardsData } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, LinkButton, Loaded, Notice, Sheet, Tag, Text, useErrorText } from "@/ui";
import { FormScreen } from "@/ui/FormScreen";
import { Method } from "@/ui/Method";
import { useFormData } from "@/ui/useFormData";
import { payoffCards, ratesBody } from "@/utils/cardPayoff";
import { amountText } from "@/utils/format";

type Input = { monthly: string; rates: Record<number, string> };
type Terms = NonNullable<CardPayoff["restructuring"]>["terms"];

/** "Borçtan çıkış planı" (ADR 0084): kart borcu ne zaman biter, ne kadar faiz işler? Hiçbir şey kaydedilmez. */
export default function CardPayoffScreen() {
    const t = useTranslations("cardPayoff");
    const tMobile = useTranslations("mobile");
    const errorText = useErrorText();
    const [input, setInput] = useState<Input>({ monthly: "", rates: {} });
    const [missing, setMissing] = useState(false);
    const cards = useFormData(["card-payoff"], async (signal) => payoffCards((await getData<CardsData>("/cards", undefined, signal)).cards));
    const payoff = useMutation({
        mutationFn: async () => (await request<{ data: CardPayoff }>("POST", "/cards/payoff", { body: { monthly: normalizeAmountInput(input.monthly), rates: ratesBody(input.rates) } })).data,
    });
    const submit = () => {
        const empty = input.monthly.trim() === "";
        setMissing(empty);
        if (!empty) payoff.mutate();
    };
    const error = missing ? tMobile("form.amountRequired") : payoff.isError ? errorText(payoff.error, tMobile("error.failed")) : null;

    return (
        // Anahtar değişince sonuç sayfanın başından açılır.
        <FormScreen key={payoff.data ? "result" : "form"} title={t("title")}>
            {payoff.data ? (
                <Result payoff={payoff.data} onAgain={payoff.reset} />
            ) : (
                <>
                    <Text tone="ink2">{t("note")}</Text>
                    <Loaded query={cards}>
                        {({ ready, withoutLimit }) => (
                            <>
                                {withoutLimit.length > 0 && <WithoutLimit cards={withoutLimit} />}
                                {ready.length > 0 ? <PlanForm cards={ready} value={input} onChange={setInput} error={error} busy={payoff.isPending} onSubmit={submit} /> : withoutLimit.length === 0 && <Notice tone="accent">{t("noCards")}</Notice>}
                            </>
                        )}
                    </Loaded>
                </>
            )}
        </FormScreen>
    );
}

function WithoutLimit({ cards }: { cards: CardOverview[] }) {
    const t = useTranslations("cardPayoff");
    return (
        <View style={{ gap: 4 }}>
            <Notice tone="accent">{t("noLimit")}</Notice>
            {cards.map((c) => <LinkButton key={c.account_id} label={c.name} onPress={() => router.replace({ pathname: "/hesap-duzenle", params: { id: c.account_id } })} />)}
        </View>
    );
}

function PlanForm({ cards, value, onChange, error, busy, onSubmit }: { cards: CardOverview[]; value: Input; onChange: (value: Input) => void; error: string | null; busy: boolean; onSubmit: () => void }) {
    const t = useTranslations("cardPayoff");
    const tPayoff = useTranslations("debts.payoff");
    const { money } = useFormat();
    const { locale } = usePreferences();
    const [showRates, setShowRates] = useState(Object.values(value.rates).some((rate) => rate !== ""));
    const placeholder = amountText("0.00", locale);
    return (
        <>
            <Sheet title={t("form")}>
                {cards.map((c, i) => <Line key={c.account_id} label={c.name} last={i === cards.length - 1}><Text font="strong">{money(fromMinor(c.debt_minor), c.currency)}</Text></Line>)}
            </Sheet>
            <Field label={t("monthly")} hint={t("monthlyHint")} value={value.monthly} onChangeText={(monthly) => onChange({ ...value, monthly })} placeholder={placeholder} keyboardType="decimal-pad" autoFocus />
            <LinkButton label={t("rates")} expanded={showRates} onPress={() => setShowRates(!showRates)} />
            {showRates && (
                <>
                    {cards.map((c) => <Field key={c.account_id} label={t("rateOf", { name: c.name })} value={value.rates[c.account_id] ?? ""} onChangeText={(rate) => onChange({ ...value, rates: { ...value.rates, [c.account_id]: rate } })} placeholder={placeholder} keyboardType="decimal-pad" />)}
                    <Text size="small" tone="ink3">{t("ratesHint")}</Text>
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={tPayoff("submit")} busy={busy} onPress={onSubmit} />
        </>
    );
}

function Result({ payoff, onAgain }: { payoff: CardPayoff; onAgain: () => void }) {
    const t = useTranslations("cardPayoff");
    const tPayoff = useTranslations("debts.payoff");
    const tMobile = useTranslations("mobile.payoff");
    const tCharts = useTranslations("common.charts");
    const { money, month, monthName, percent } = useFormat();
    const { plans, best, currency, minimum, rate_caps: caps } = payoff;
    const single = plans.length === 1;
    const rate = (value: string) => tCharts("sharePercent", { value: percent(value) });
    return (
        <>
            {plans.length === 0 && (
                <Sheet title={t("short")}>
                    <View style={{ padding: 16, gap: 6 }}>
                        <Text font="strong">{t("shortText", { amount: money(payoff.least, currency) })}</Text>
                        <Text size="small" tone="ink2">{t("shortWhy")}</Text>
                    </View>
                </Sheet>
            )}
            {plans.map((plan) => (
                <Sheet key={plan.order} title={single ? t("monthlyPlan", { amount: money(payoff.monthly, currency) }) : t(plan.order)} aside={!single && plan.order === best && <Tag tone="accent">{tPayoff("best")}</Tag>}>
                    <View style={{ padding: 16, gap: 6 }}>
                        <Text size="title" font="serif">{t("ends", { date: month(plan.ends_in) })}</Text>
                        <Text tone="ink2">
                            {minorOf(plan.interest) === 0 ? t("noInterest") : t("interest", { amount: money(plan.interest, currency) })}
                            {(plan.months_saved > 0 || minorOf(plan.interest_saved) > 0) && ` ${t("saved", { count: plan.months_saved, amount: money(plan.interest_saved, currency) })}`}
                        </Text>
                    </View>
                    {plan.cards.length > 1 && plan.cards.map((card, i) => (
                        <Line key={card.id} label={card.name} hint={t("ends", { date: month(card.ends_in) })} last={i === plan.cards.length - 1}>
                            <View style={{ alignItems: "flex-end" }}>
                                <Text>{money(card.first_payment, currency)}</Text>
                                <Text size="small" tone="ink3">{t("firstPayment", { month: monthName(payoff.first_month) })}</Text>
                            </View>
                        </Line>
                    ))}
                </Sheet>
            ))}
            <Text tone="ink2">
                <Text font="strong">{t("minimum")}:</Text> {t("minimumText", { date: month(minimum.ends_in), interest: money(minimum.interest, currency) })}
                {plans.length > 0 && ` ${t("least", { amount: money(payoff.least, currency) })}`}
            </Text>
            <LinkButton label={tMobile("again")} onPress={onAgain} />
            {payoff.restructuring && <Restructured data={payoff.restructuring} currency={currency} rate={rate(payoff.restructuring.rate)} />}
            <Method paragraphs={[t("methodSpending"), t("methodMinimum"), t("methodRate", { low: rate(caps.low), mid: rate(caps.mid), high: rate(caps.high) }), t("methodEstimate")]} />
        </>
    );
}

/** Borcun 12, 24, 36 ve 48 aya bölünmüş hâli; başvuru süresi bitince sunucu göndermez. */
function Restructured({ data, currency, rate }: { data: NonNullable<CardPayoff["restructuring"]>; currency: string; rate: string }) {
    const t = useTranslations("cardPayoff");
    const { money, date } = useFormat();
    const [showCards, setShowCards] = useState(false);
    const rows = (terms: Terms, showFits: boolean) => terms.map((term) => (
        <Line key={term.months} label={t("restructureMonths", { count: term.months })} hint={`${t("restructureExtra")}: ${money(term.extra, currency)}`}>
            <View style={{ alignItems: "flex-end", gap: 2 }}>
                <Text font="strong">{money(term.installment, currency)}</Text>
                {showFits && term.fits && <Text size="small" tone="ink3">{t("restructureFits")}</Text>}
            </View>
        </Line>
    ));
    return (
        <Sheet title={t("restructure")}>
            <View style={{ padding: 16, gap: 6 }}>
                <Text tone="ink2">{t("restructureText", { date: date(data.until) })}</Text>
                <Text>{t("restructureDebt", { amount: money(data.debt, currency) })}</Text>
                <Text size="small" tone="ink3">{t("restructureMonthly")}:</Text>
            </View>
            {rows(data.terms, true)}
            <View style={{ padding: 16, gap: 8 }}>
                {data.cards.length > 0 && <LinkButton label={t("restructureCards")} expanded={showCards} onPress={() => setShowCards(!showCards)} />}
                {showCards && data.cards.map((card) => (
                    <View key={card.id} style={{ marginHorizontal: -16 }}>
                        <Text font="strong" accessibilityRole="header" style={{ paddingHorizontal: 16, paddingTop: 8 }}>{card.name}</Text>
                        {rows(card.terms, false)}
                    </View>
                ))}
                <Text size="small" tone="ink2">{t("restructureWho")}</Text>
                <Text size="small" tone="ink2">{t("restructureRate", { rate })}</Text>
                <Text size="small" tone="ink2">{t("restructureAfter")}</Text>
            </View>
        </Sheet>
    );
}
