import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { SpendingPlan } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Amount, Button, Empty, Line, LinkButton, Loaded, Notice, Sheet, Text } from "@/ui";
import { DatedRow } from "@/ui/DatedRow";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useCurrency } from "@/ui/useCurrency";
import { usePerson } from "@/ui/usePerson";
import { useWrite } from "@/ui/useWrite";

/** Sonraki gelire kadar günlük ve haftalık limit (ADR 0059). Bütün hesabı sunucu yapar. */
export default function SpendingPlanScreen() {
    const t = useTranslations("plan");
    const { currency, hasAccount, switcher } = useCurrency();
    const plan = useQuery({ queryKey: ["ledger", "spending-plan", currency], queryFn: ({ signal }) => getData<SpendingPlan>("/spending-plan", { currency }, signal) });
    return (
        <Page back title={t("title")} onRefresh={plan.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            {switcher}
            {hasAccount === false ? <NoAccount /> : <Loaded query={plan}>{(data) => <PlanView plan={data} />}</Loaded>}
            <Method paragraphs={t.raw("method.body") as string[]} />
        </Page>
    );
}

function NoAccount() {
    const t = useTranslations("plan.empty");
    const tAccounts = useTranslations("accounts.accountForm");
    return (
        <Sheet>
            <Empty title={t("title")} hint={t("hint")} />
            <Button label={tAccounts("createTitle")} onPress={() => router.push("/hesap-duzenle")} style={{ marginHorizontal: 16, marginBottom: 16 }} />
        </Sheet>
    );
}

function PlanView({ plan }: { plan: SpendingPlan }) {
    const t = useTranslations("plan");
    const { currency } = plan;
    return (
        <>
            {plan.status === "no_account" && <Notice tone="accent">{t("noSpendingAccount")}</Notice>}
            {plan.status === "needs_period" && <PickPeriod currency={currency} />}
            {plan.plan && <Limits figures={plan.plan} currency={currency} />}
            <Button variant="quiet" label={t("settings.title")} onPress={() => router.push({ pathname: "/harcama-plani-ayar", params: { currency } })} />
            {plan.plan && <Details figures={plan.plan} currency={currency} />}
        </>
    );
}

/** Gelir günü bilinmiyor: plan seçilen süre için yapılır. */
function PickPeriod({ currency }: { currency: string }) {
    const t = useTranslations("plan");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    const pick = (days: number) =>
        void act({ name: `period-${days}`, send: () => request("PUT", "/spending-plan/settings", { body: { currency, source: "period", period_days: days } }), done: t("settings.saved"), failed: tError("failed") });
    return (
        <>
            <Notice tone="accent">{t("needsPeriod")}</Notice>
            <View style={{ flexDirection: "row", gap: 8 }}>
                {[7, 14, 30].map((days) => <Button key={days} variant="quiet" label={t("days", { days })} busy={busy === `period-${days}`} disabled={busy !== null} onPress={() => pick(days)} style={{ flex: 1 }} />)}
            </View>
        </>
    );
}

type Figures = NonNullable<SpendingPlan["plan"]>;

function Limits({ figures: p, currency }: { figures: Figures; currency: string }) {
    const t = useTranslations("plan");
    const { money, signed, day, weekday } = useFormat();
    const { hidden } = usePreferences();
    const limit = minorOf(p.daily_limit);
    const left = limit - minorOf(p.spent_today);
    const lowest = t("lowest", { date: day(p.lowest.date), amount: signed(p.lowest.balance, currency) });
    return (
        <>
            <View style={{ gap: 4 }}>
                <Text size="small" tone="ink2">{t("daily")}</Text>
                <Amount value={p.daily_limit} currency={currency} size="hero" font="serif" tone={limit > 0 ? "ink" : "danger"} numberOfLines={1} adjustsFontSizeToFit />
                <Text size="small" tone="ink3">{t("dailyNote", { days: p.days_left })}</Text>
            </View>
            <Sheet>
                <Line label={t("weekly")} hint={p.days_left < 7 ? t("weeklyShort", { days: p.days_left }) : undefined}><Amount value={p.weekly_limit} currency={currency} font="strong" /></Line>
                <Line last label={t("free")} hint={t("freeNote", { date: day(p.to) })}><Amount value={p.free} currency={currency} font="strong" tone={minorOf(p.free) < 0 ? "danger" : "ink"} /></Line>
            </Sheet>
            <View style={{ gap: 10 }}>
                <Text tone="ink2">
                    {p.payday === null ? t("periodLeft", { count: p.days_left }) : t("paydayIn", { count: p.days_left, date: weekday(p.payday) })}
                    {p.source === "detected" && ` ${t("detected")}`}
                </Text>
                <Text tone="ink2">
                    {t("spentToday", { amount: money(p.spent_today, currency) })}
                    {limit > 0 && !hidden && ` ${t(left >= 0 ? "under" : "over", { amount: money(fromMinor(Math.abs(left)), currency) })}`}
                </Text>
                {p.extra_today !== null && <Text tone="ink2">{t(minorOf(p.extra_today) > 0 ? "extra" : "extraNone", { amount: money(p.extra_today, currency), usual: money(p.usual_daily ?? 0, currency) })}</Text>}
                {p.card_plan && <LinkButton tone="accent" label={t("cardPlan")} onPress={() => router.push("/borctan-cikis")} />}
                {p.limited_by !== null && <Text tone="ink2">{t("limitedBy", { date: day(p.limited_by) })}</Text>}
                {p.estimated_bill_count > 0 && <LinkButton tone="accent" label={t("estimated", { count: p.estimated_bill_count })} onPress={() => router.push("/duzenli")} />}
                {p.critical_on === null && <Text tone="ink2">{lowest}</Text>}
            </View>
            {p.critical_on !== null && <Notice>{t("critical", { date: weekday(p.critical_on) })} {lowest}</Notice>}
        </>
    );
}

function Details({ figures: p, currency }: { figures: Figures; currency: string }) {
    const t = useTranslations("plan");
    const tCashflow = useTranslations("cashflow");
    const person = usePerson();
    const costs = [
        ["bills", p.payments.bills],
        ["estimatedBills", p.payments.estimated_bills],
        ["loans", p.payments.loans],
        ["cards", p.payments.cards],
        ["debts", p.payments.debts],
        ["other", p.payments.other],
        ["savings", p.planned_savings],
        ["reserve", p.reserve],
    ] as const;
    return (
        <>
            <Sheet title={t("sum.title")}>
                <Line label={t("sum.cash")}><Amount value={p.cash} currency={currency} /></Line>
                {minorOf(p.expected_income) > 0 && <Line label={t("sum.income")}><Amount value={p.expected_income} currency={currency} kind="income" /></Line>}
                {costs.map(([key, value]) => (key === "bills" || minorOf(value) !== 0) && <Line key={key} label={t(`sum.${key}`)}><Amount value={value} currency={currency} kind={minorOf(value) === 0 ? undefined : "expense"} /></Line>)}
                <Line last label={t("free")}><Amount value={p.free} currency={currency} font="strong" tone={minorOf(p.free) < 0 ? "danger" : "ink"} /></Line>
            </Sheet>
            <Sheet title={t("items.title")} aside={<LinkButton label={tCashflow("title")} onPress={() => router.push("/nakit-akisi")} />}>
                {p.items.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("items.empty")}</Text>}
                {p.items.map((item, i) => {
                    const kind = t(`items.kind.${item.kind}`);
                    return <DatedRow key={i} date={item.date} title={(item.kind === "debt" ? person(item.title) : item.title) || kind} notes={[kind, ...(item.estimated ? [t("items.estimated")] : [])]} amount={item.amount} currency={currency} type={item.type} />;
                })}
            </Sheet>
            <Sheet title={`${t("reliability.title")}: ${t(`reliability.level.${p.reliability.level}`)}`}>
                {p.reliability.reasons.length > 0 && (
                    <View style={{ padding: 16, gap: 10 }}>
                        {p.reliability.reasons.map((reason) => <Text key={reason} tone="ink2">{t(`reliability.reason.${reason}`, { count: p.history_months })}</Text>)}
                    </View>
                )}
            </Sheet>
        </>
    );
}
