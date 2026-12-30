import { router, useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Subscription, SubscriptionSummary } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Line, LinkButton, Loaded, Notice, Segments, Select, Sheet, Text } from "@/ui";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { amountText } from "@/utils/format";
import { IMPORTANCES, USAGES } from "@/utils/subscriptions";

type Start = { item: Subscription | undefined; detail: SubscriptionSummary["details"][number] | undefined; alternative: SubscriptionSummary["alternatives"][number] | undefined };

/** Bir aboneliğin fiyat geçmişi, kullanım işaretleri ve başka fiyatla karşılaştırması (ADR 0063). */
export default function SubscriptionScreen() {
    const { id } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("subscriptions");
    const form = useFormData<Start>(["subscription", id], async (signal) => {
        const [items, summary] = await Promise.all([getData<Subscription[]>("/subscriptions", undefined, signal), getData<SubscriptionSummary>("/subscriptions/summary", undefined, signal)]);
        return { item: items.find((i) => i.rule.id === Number(id)), detail: summary.details.find((d) => d.rule_id === Number(id)), alternative: summary.alternatives.find((a) => a.rule_id === Number(id)) };
    });
    const rule = form.data?.item?.rule;
    return (
        <FormScreen title={rule?.description || rule?.category || t("title")}>
            <Loaded query={form}>{({ item, ...marks }) => (item === undefined ? <Notice tone="accent">{t("emptyTitle")}</Notice> : <Detail item={item} {...marks} />)}</Loaded>
        </FormScreen>
    );
}

function Detail({ item, detail, alternative }: { item: Subscription } & Omit<Start, "item">) {
    const t = useTranslations("subscriptions");
    const { money, date } = useFormat();
    const { rule, prices } = item;
    const difference = alternative === undefined ? 0 : minorOf(alternative.difference);
    return (
        <>
            {!rule.paused && (
                <View>
                    <Text tone="ink2">{t("detail.ifClosed", { amount: money(item.yearly, rule.currency) })}</Text>
                    {detail?.restarted_on && <Text size="small" tone="ink3">{t("cancelled.again", { date: date(detail.restarted_on) })}</Text>}
                    <LinkButton tone="accent" label={t("detail.try")} onPress={() => router.push({ pathname: "/senaryo-duzenle", params: { template: "cancel_subscription", rule: rule.id } })} />
                </View>
            )}
            {prices.length > 1 && (
                <Sheet title={t("history")}>
                    {prices.map((price, i) => {
                        const step = i + 1 < prices.length ? minorOf(price.amount) - minorOf(prices[i + 1].amount) : 0;
                        return (
                            <Line key={price.date} last={i === prices.length - 1} label={date(price.date)} hint={step === 0 ? undefined : t(step > 0 ? "priceUp" : "priceDown", { amount: money(fromMinor(Math.abs(step)), rule.currency) })}>
                                <Text style={{ fontVariant: ["tabular-nums"] }}>{money(price.amount, rule.currency)}</Text>
                            </Line>
                        );
                    })}
                </Sheet>
            )}
            {alternative !== undefined && <Notice tone="accent">{difference === 0 ? t("detail.same") : t(difference > 0 ? "detail.cheaper" : "detail.dearer", { amount: money(fromMinor(Math.abs(difference)), rule.currency) })}</Notice>}
            {!rule.paused && <Marks item={item} detail={detail} />}
            <Button variant="quiet" label={t("manage")} onPress={() => router.push({ pathname: "/kural", params: { id: rule.id } })} />
        </>
    );
}

function Marks({ item: { rule }, detail }: { item: Subscription; detail: Start["detail"] }) {
    const t = useTranslations("subscriptions.detail");
    const tError = useTranslations("mobile.error");
    const { locale, hidden } = usePreferences();
    const { busy, error, save } = useWrite();
    const [usage, setUsage] = useState<(typeof USAGES)[number] | "none">(detail?.usage ?? "none");
    const [importance, setImportance] = useState<(typeof IMPORTANCES)[number] | "none">(detail?.importance ?? "none");
    const [trial, setTrial] = useState(detail?.trial_ends_on ?? null);
    const [amount, setAmount] = useState(amountText(detail?.alternative_amount, locale));
    const [period, setPeriod] = useState(detail?.alternative_period ?? "yearly");

    const submit = () => {
        const body = {
            usage: usage === "none" ? null : usage,
            importance: importance === "none" ? null : importance,
            trial_ends_on: trial,
            // Gizlilik modunda tutar alanı yoktur; kayıtlı fiyat değişmez.
            ...(hidden ? {} : { alternative_amount: normalizeAmountInput(amount) || null, alternative_period: period }),
        };
        void save({ name: "save", send: () => request("PUT", `/subscriptions/${rule.id}/details`, { body }), done: t("saved", { name: rule.description || rule.category || "—" }), failed: tError("failed") });
    };

    return (
        <>
            <Text size="title" font="serif" accessibilityRole="header">{t("title")}</Text>
            <Select label={t("usage")} options={[{ value: "none", label: t("none") }, ...USAGES.map((value) => ({ value, label: t(`usages.${value}`) }))]} value={usage} onChange={setUsage} />
            <Select label={t("importance")} options={[{ value: "none", label: t("none") }, ...IMPORTANCES.map((value) => ({ value, label: t(`importances.${value}`) }))]} value={importance} onChange={setImportance} />
            <DateField label={t("trial")} value={trial} onChange={setTrial} onClear={() => setTrial(null)} />
            {!hidden && (
                <>
                    <Field label={t("alternative")} hint={t("alternativeHint", { currency: rule.currency })} value={amount} onChangeText={setAmount} placeholder="0,00" keyboardType="decimal-pad" />
                    <View style={{ gap: 6 }}>
                        <Text size="small" tone="ink2" font="strong">{t("period")}</Text>
                        <Segments label={t("period")} value={period} onChange={setPeriod} options={[{ value: "monthly", label: t("periods.monthly") }, { value: "yearly", label: t("periods.yearly") }]} />
                    </View>
                </>
            )}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t("save")} busy={busy !== null} onPress={submit} />
        </>
    );
}
