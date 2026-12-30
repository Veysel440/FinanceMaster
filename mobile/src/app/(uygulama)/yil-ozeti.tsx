import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { request } from "@/api/client";
import type { YearReview, YearReviewPage } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Amount, Empty, Line, LinkButton, LinkRow, Loaded, Select, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { TrendChart } from "@/ui/TrendChart";
import { useCurrency } from "@/ui/useCurrency";

const TOP_CATEGORIES = 8;

/** Bir yılın özeti (ADR 0056), tek para biriminde. Süren yıl, geçen yılın aynı günleriyle kıyaslanır. */
export default function YearReviewScreen() {
    const t = useTranslations("year");
    const tMenu = useTranslations();
    const { day } = useFormat();
    const { currency, switcher } = useCurrency();
    const [year, setYear] = useState<number | null>(null);
    const review = useQuery({
        queryKey: ["ledger", "year-review", currency, year],
        queryFn: ({ signal }) => request<YearReviewPage>("GET", "/year-review", { query: { year, currency }, signal }),
        placeholderData: (previous) => previous,
    });
    return (
        <Page back title={review.data ? t("title", { year: review.data.meta.year }) : tMenu("yearReview")} onRefresh={review.refetch}>
            {switcher}
            <Loaded query={review}>
                {({ data, meta }) => (
                    <>
                        {meta.years.length > 1 && <Select label={t("year")} options={meta.years.map((y) => ({ value: y, label: String(y) }))} value={meta.year} onChange={setYear} />}
                        {!data.to.endsWith("-12-31") && <Text tone="ink2">{t("soFar", { from: day(data.from), to: day(data.to) })}</Text>}
                        <Review review={data} currency={meta.currency} year={meta.year} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Review({ review, currency, year }: { review: YearReview; currency: string; year: number }) {
    const t = useTranslations("year");
    const tReports = useTranslations("web.reports");
    const tCharts = useTranslations("common.charts");
    const tSubscriptions = useTranslations("subscriptions");
    const { hidden } = usePreferences();
    const { money, date, day, monthName } = useFormat();
    const percent = (value: number) => tCharts("sharePercent", { value: String(value) });
    // Yüzde de tutarı ele verir: gizlilik modunda yazılmaz.
    const change = (value: number | null) => (value === null || hidden ? undefined : value === 0 ? tReports("same") : t(value > 0 ? "up" : "down", { pct: percent(Math.abs(value)) }));
    const { best_month: best, costliest_month: costliest } = review;
    const kept = best === null ? 0 : minorOf(best.income) - minorOf(best.expense);
    const facts = [
        costliest !== null && minorOf(costliest.expense) > 0 && t("costliest", { month: monthName(costliest.month), amount: money(costliest.expense, currency) }),
        best !== null && kept > 0 && t("best", { month: monthName(best.month), amount: money((kept / 100).toFixed(2), currency) }),
        minorOf(review.recurring_expense) > 0 && t("recurring", { amount: money(review.recurring_expense, currency) }),
    ].filter((fact) => fact !== false);
    const others = review.other_currency_count > 0 && <Text size="small" tone="ink3">{tReports("otherCurrency", { count: review.other_currency_count })}</Text>;

    if (minorOf(review.income) === 0 && minorOf(review.expense) === 0) return <>{others}<Sheet><Empty title={t("empty", { year: String(year), currency })} /></Sheet></>;
    return (
        <>
            {others}
            <View style={{ gap: 8 }}>
                <Sheet>
                    <Line label={t("income")} hint={change(review.income_change)}><Amount value={review.income} currency={currency} kind="income" /></Line>
                    <Line label={t("expense")} hint={change(review.expense_change)}><Amount value={review.expense} currency={currency} kind="expense" /></Line>
                    <Line label={t("net")}><Amount value={review.net} currency={currency} font="strong" tone={minorOf(review.net) < 0 ? "danger" : "ink"} /></Line>
                    <Line label={tReports("savingRate")} last><Text font="strong">{hidden ? "•••" : review.saving_rate === null ? tReports("noIncome") : percent(review.saving_rate)}</Text></Line>
                </Sheet>
                <Text size="small" tone="ink3">{t("compared", { from: date(review.compared_from), to: date(review.compared_to) })}</Text>
            </View>
            {facts.length > 0 && (
                <View style={{ gap: 6 }}>
                    {facts.map((fact) => <Text key={fact} tone="ink2">{fact}</Text>)}
                    {minorOf(review.recurring_expense) > 0 && <LinkButton label={tSubscriptions("title")} onPress={() => router.push("/abonelikler")} />}
                </View>
            )}
            <Sheet title={t("months")}>
                <TrendChart trend={{ labels: review.months.map((m) => m.month), income_amounts: review.months.map((m) => m.income), expense_amounts: review.months.map((m) => m.expense), currency }} />
            </Sheet>
            {review.categories.length > 0 && (
                <Sheet title={t("categories")}>
                    {review.categories.slice(0, TOP_CATEGORIES).map((c, i, shown) => (
                        <Line key={c.category_id ?? "none"} label={hidden ? c.name : `${c.name} · ${percent(c.share)}`} hint={change(c.change)} last={i === shown.length - 1}><Amount value={c.amount} currency={currency} kind="expense" /></Line>
                    ))}
                </Sheet>
            )}
            {review.biggest_expenses.length > 0 && (
                <Sheet title={t("biggest")}>
                    {review.biggest_expenses.map((e) => (
                        <LinkRow key={e.transaction_id} label={e.description || e.category || "—"} detail={[day(e.date), e.description && e.category].filter(Boolean).join(" · ")} onPress={() => router.push({ pathname: "/kayit", params: { id: e.transaction_id } })}>
                            <Amount value={e.amount} currency={currency} kind="expense" />
                        </LinkRow>
                    ))}
                </Sheet>
            )}
        </>
    );
}
