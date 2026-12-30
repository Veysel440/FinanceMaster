import { useMutation } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { ScrollView, View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { INSTALLMENT_COUNTS } from "@shared/utils/installments.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { CardOverview, CardsData, InstallmentTrial, InstallmentTrialOption } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Field, Line, LinkButton, Loaded, Notice, Select, Sheet, Tag, Text, useErrorText } from "@/ui";
import { Columns, Legend } from "@/ui/Columns";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { Method } from "@/ui/Method";
import { useFormData } from "@/ui/useFormData";
import { amountText, isoDate } from "@/utils/format";
import { lastTrialDay } from "@/utils/trial";

const TONES = { ok: "income", tight: "accent", short: "danger", limit: "danger" } as const;

type Purchase = { cardId: number | null; amount: string; count: number; day: string; cash: string };

/** Almadan önce dene (ADR 0042): taksitli alışverişin aylara, limite ve bakiyeye etkisi. Hiçbir şey kaydedilmez. */
export default function TrialScreen() {
    const t = useTranslations("trial");
    const tMobile = useTranslations("mobile");
    const tCards = useTranslations("cards.empty");
    const errorText = useErrorText();
    const [purchase, setPurchase] = useState<Purchase>(() => ({ cardId: null, amount: "", count: 6, day: isoDate(new Date()), cash: "" }));
    const [missing, setMissing] = useState(false);
    const cards = useFormData(["trial"], async (signal) => (await getData<CardsData>("/cards", undefined, signal)).cards);
    const card = cards.data?.find((c) => c.account_id === purchase.cardId) ?? cards.data?.[0];
    const trial = useMutation({
        mutationFn: async () => {
            const body = { account_id: card?.account_id, amount: normalizeAmountInput(purchase.amount), installment_count: purchase.count, purchase_date: purchase.day, cash_price: normalizeAmountInput(purchase.cash) || null };
            return (await request<{ data: InstallmentTrial }>("POST", "/installment-plans/trial", { body })).data;
        },
    });
    const submit = () => {
        const empty = purchase.amount.trim() === "";
        setMissing(empty);
        if (!empty) trial.mutate();
    };
    // Tarih taşınmaz: kayıt formu ileri gün almaz, alışveriş günü orada bugünle açılır.
    const buy = () => router.replace({ pathname: "/taksit", params: { account: card?.account_id, amount: purchase.amount, count: purchase.count } });
    const error = missing ? tMobile("form.amountRequired") : trial.isError ? errorText(trial.error, tMobile("error.failed")) : null;

    return (
        // Anahtar değişince sonuç sayfanın başından açılır.
        <FormScreen key={trial.data ? "result" : "form"} title={t("title")}>
            {trial.data && card ? (
                <Result trial={trial.data} card={card} onAgain={trial.reset} onBuy={buy} />
            ) : (
                <>
                    <Text tone="ink2">{t("note")}</Text>
                    <Loaded query={cards}>
                        {(list) => (card === undefined ? <Notice tone="accent">{tCards("hint")}</Notice> : <PurchaseForm cards={list} card={card} value={purchase} onChange={setPurchase} error={error} busy={trial.isPending} onSubmit={submit} />)}
                    </Loaded>
                </>
            )}
        </FormScreen>
    );
}

type FormProps = { cards: CardOverview[]; card: CardOverview; value: Purchase; onChange: (value: Purchase) => void; error: string | null; busy: boolean; onSubmit: () => void };

function PurchaseForm({ cards, card, value, onChange, error, busy, onSubmit }: FormProps) {
    const t = useTranslations("trial.form");
    const tForm = useTranslations("cards.form");
    const { locale } = usePreferences();
    const today = isoDate(new Date());
    const set = (change: Partial<Purchase>) => onChange({ ...value, ...change });
    const placeholder = amountText("0.00", locale);
    return (
        <>
            {cards.length > 1 && <Select label={tForm("card")} options={cards.map((c) => ({ value: c.account_id, label: c.name, detail: c.currency }))} value={card.account_id} onChange={(cardId) => set({ cardId })} />}
            <Field label={t("amount", { currency: card.currency })} value={value.amount} onChangeText={(amount) => set({ amount })} placeholder={placeholder} keyboardType="decimal-pad" autoFocus />
            <Select label={tForm("count")} options={INSTALLMENT_COUNTS.map((n) => ({ value: n, label: String(n) }))} value={value.count} onChange={(count) => set({ count })} />
            <DateField label={t("date")} value={value.day} onChange={(day) => set({ day })} min={today} max={lastTrialDay(today)} />
            <Field label={t("cash")} hint={t("cashHint")} value={value.cash} onChangeText={(cash) => set({ cash })} placeholder={placeholder} keyboardType="decimal-pad" />
            {card.statement_day === null && <Text size="small" tone="ink3">{tForm("noCycleHint")}</Text>}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("submit")} busy={busy} onPress={onSubmit} />
        </>
    );
}

function Result({ trial, card, onAgain, onBuy }: { trial: InstallmentTrial; card: CardOverview; onAgain: () => void; onBuy: () => void }) {
    const t = useTranslations("trial");
    const tMobile = useTranslations("mobile.trial");
    const { money, signed, date, month } = useFormat();
    const { hidden } = usePreferences();
    const { chosen, base, limit, currency, max_total: max, cash, peak_before: before } = trial;
    const count = chosen.installment_count;
    const available = Math.max(0, minorOf(limit?.available));
    const amount = (value: string) => signed(value, currency);

    return (
        <>
            <Sheet title={`${money(chosen.total, currency)} · ${t("result.count", { count })}`} aside={<Text size="small" tone="ink3" style={{ flexShrink: 1 }}>{card.name}</Text>}>
                <View style={{ padding: 16, gap: 8, alignItems: "flex-start" }}>
                    <Tag tone={TONES[chosen.verdict]}>{t(`verdict.${chosen.verdict}.tag`)}</Tag>
                    <Text>
                        {chosen.verdict === "short"
                            ? t("verdict.short.body", { date: date(chosen.first_negative_on ?? "") })
                            : chosen.verdict === "limit"
                              ? t("verdict.limit.body", { available: money(fromMinor(available), currency), missing: money(fromMinor(minorOf(chosen.total) - available), currency) })
                              : t(`verdict.${chosen.verdict}.body`)}
                    </Text>
                    {base.first_negative_on !== null ? (
                        <Text size="small" tone="ink2">{t("verdict.planShort", { date: date(base.first_negative_on) })}</Text>
                    ) : (
                        chosen.verdict === "limit" && chosen.first_negative_on !== null && <Text size="small" tone="ink2">{t("verdict.short.body", { date: date(chosen.first_negative_on) })}</Text>
                    )}
                </View>
                <Line label={t("result.monthly")} hint={[chosen.first_installment !== chosen.installment && t("result.uneven", { first: money(chosen.first_installment, currency) }), t("result.until", { date: date(chosen.ends_on) })].filter(Boolean).join(" · ")}>
                    <Text font="strong">{money(chosen.installment, currency)}</Text>
                </Line>
                <Line label={t("result.peak")} hint={t("result.peakHint", { month: month(chosen.peak.month), before: money(before, currency) })}><Text font="strong">{money(chosen.peak.amount, currency)}</Text></Line>
                <Line label={t("result.lowest")} hint={t("result.lowestHint", { date: date(chosen.lowest.date), before: amount(base.lowest.balance) })}>
                    <Text font="strong" tone={minorOf(chosen.lowest.balance) < 0 ? "danger" : "ink"}>{amount(chosen.lowest.balance)}</Text>
                </Line>
                <Line last label={t("result.limit")} hint={limit ? t("result.limitHint", { available: amount(limit.available) }) : undefined}>
                    {limit ? <Text font="strong" tone={minorOf(limit.after) < 0 ? "danger" : "ink"}>{amount(limit.after)}</Text> : <Text tone="ink3">{t("result.noLimit")}</Text>}
                </Line>
            </Sheet>
            {max !== null && minorOf(max) > 0 && <Text tone="ink2">{t(limit ? "result.max" : "result.maxNoLimit", { count, amount: money(max, currency) })}</Text>}
            <View style={{ gap: 4 }}>
                <Button variant="quiet" label={t("result.save")} onPress={onBuy} />
                <Text size="small" tone="ink3">{t("result.saveHint")}</Text>
            </View>
            <LinkButton label={tMobile("again")} onPress={onAgain} />
            {!hidden && <Load trial={trial} />}
            <Options trial={trial} />
            {cash !== null && <Price cash={cash} currency={currency} />}
            <Method paragraphs={(["cash", "horizon", "limit", "rules"] as const).map((key) => t(`method.${key}`))} />
        </>
    );
}

/** Aylara göre taksit yükü: süren planlar ve bu alışveriş yan yana. */
function Load({ trial: { months, chosen, currency } }: { trial: InstallmentTrial }) {
    const t = useTranslations("trial.load");
    const colors = useColors();
    const { money, month, shortMonth } = useFormat();
    const [selected, setSelected] = useState(chosen.peak.month);
    const current = months.find((m) => m.month === selected);
    const spoken = (m: InstallmentTrial["months"][number]) => `${month(m.month)}: ${t("current")} ${money(m.current, currency)}, ${t("added")} ${money(m.added, currency)}`;
    return (
        <Sheet title={t("title")}>
            {current && (
                <Line last label={month(current.month)} hint={`${t("current")} ${money(current.current, currency)} · ${t("added")} ${money(current.added, currency)}`}>
                    <Text font="strong">{money(fromMinor(minorOf(current.current) + minorOf(current.added)), currency)}</Text>
                </Line>
            )}
            {/* Uzun taksitte sütunlar sıkışmaz, yana kayar. */}
            <ScrollView horizontal contentContainerStyle={{ flexGrow: 1 }}>
                <View style={{ flexGrow: 1, minWidth: months.length * 28 }}>
                    <Columns columns={months.map((m) => ({ key: m.month, label: shortMonth(m.month), spoken: spoken(m), bars: [{ minor: minorOf(m.current), color: colors.ink }, { minor: minorOf(m.added), color: colors.accent }] }))} selected={selected} onSelect={setSelected} />
                </View>
            </ScrollView>
            <Legend items={[{ color: colors.ink, label: t("current") }, { color: colors.accent, label: t("added") }]} />
        </Sheet>
    );
}

function Options({ trial: { options, chosen, cash, currency } }: { trial: InstallmentTrial }) {
    const t = useTranslations("trial");
    const colors = useColors();
    const { money } = useFormat();
    const row = (o: InstallmentTrialOption) => (
        <View key={o.installment_count} accessible style={{ flexDirection: "row", alignItems: "center", gap: 12, paddingHorizontal: 16, paddingVertical: 10, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: o.installment_count === chosen.installment_count ? colors.paper2 : "transparent" }}>
            <View style={{ flex: 1 }}>
                <Text font={o.installment_count === chosen.installment_count ? "strong" : "text"}>{o.installment_count === 1 ? t("result.single") : t("result.count", { count: o.installment_count })}</Text>
                <Text size="small" tone="ink3">{t("options.peak")}: {money(o.peak.amount, currency)}</Text>
            </View>
            <View style={{ alignItems: "flex-end", gap: 4 }}>
                <Text>{money(o.installment, currency)}</Text>
                <Tag tone={TONES[o.verdict]}>{t(`verdict.${o.verdict}.tag`)}</Tag>
            </View>
        </View>
    );
    return (
        <Sheet title={t("options.title")} aside={<Text size="small" tone="ink3">{t("options.monthly")}</Text>}>
            {options.map(row)}
            <Text size="small" tone="ink3" style={{ padding: 16 }}>{t(cash ? "options.cash" : "options.same")}</Text>
        </Sheet>
    );
}

/** Peşin fiyata göre vade farkı ve aylık faiz karşılığı. */
function Price({ cash, currency }: { cash: NonNullable<InstallmentTrial["cash"]>; currency: InstallmentTrial["currency"] }) {
    const t = useTranslations("trial.price");
    const tCharts = useTranslations("common.charts");
    const { money, percent, share } = useFormat();
    const extra = minorOf(cash.extra);
    const values = { extra: money(cash.extra, currency), percent: tCharts("sharePercent", { value: share(extra, minorOf(cash.price)) }) };
    const text = () => {
        if (extra === 0) return t("same");
        if (extra < 0) return t("cheaper", values);
        return cash.monthly_rate === null ? t("extraHigh", values) : t("extra", { ...values, rate: tCharts("sharePercent", { value: percent(cash.monthly_rate) }) });
    };
    return <Sheet title={t("title")}><Text style={{ padding: 16 }}>{text()}</Text></Sheet>;
}
