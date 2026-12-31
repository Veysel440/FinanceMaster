import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Eye, EyeOff } from "@/ui/icons";
import React from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { budgetPeriod, budgetUsage, periodProgress } from "@shared/utils/budget.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, Budget, CategoryBreakdown, DemoStatus, Forecast, PageMeta, Summary, Transaction } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, IconButton, Line, LinkButton, Loaded, Meter, Notice, Sheet, Text } from "@/ui";
import { CategoryBars } from "@/ui/CategoryBars";
import { DailySpending } from "@/ui/DailySpending";
import { DeletionBanner } from "@/ui/DeletionBanner";
import { EntryRow } from "@/ui/EntryRow";
import { NotificationBell } from "@/ui/NotificationBell";
import { Page } from "@/ui/Page";
import { TodaySheet } from "@/ui/TodaySheet";
import { isoDate } from "@/utils/format";

const TOP_CATEGORIES = 6;
/** Nakit akışı sayfasının ilk görünümüyle aynı süre. */
const DAYS = 30;

export default function Overview() {
    const t = useTranslations("dashboard");
    const tCommon = useTranslations("common");
    const tDemo = useTranslations("demo.banner");
    const colors = useColors();
    const { user } = useAuth();
    const { hidden, setHidden } = usePreferences();
    const { month, day } = useFormat();

    const today = isoDate(new Date());
    // Ayın ileri tarihli kayıtları katılmaz.
    const range = { period: "custom", start_date: `${today.slice(0, 7)}-01`, end_date: today };

    const overview = useQuery({
        queryKey: ["ledger", "overview", today],
        queryFn: async ({ signal }) => {
            const [summary, breakdown, budgets, recent, accounts] = await Promise.all([
                getData<Summary>("/reports/summary", range, signal),
                getData<CategoryBreakdown>("/reports/category-breakdown", range, signal),
                getData<Budget[]>("/budgets", undefined, signal),
                request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { signal }),
                getData<Account[]>("/accounts", undefined, signal),
            ]);
            return {
                summary,
                breakdown,
                // Yanıtta geçmiş ve gelecek ayların bütçeleri de vardır.
                budgets: budgets.filter((b) => periodProgress(budgetPeriod(b), today) !== undefined),
                recent: recent.data.slice(0, 6),
                hasAccount: accounts.length > 0,
            };
        },
    });
    const demo = useQuery({ queryKey: ["demo-status"], queryFn: ({ signal }) => getData<DemoStatus>("/demo", undefined, signal), staleTime: 10 * 60_000, enabled: user?.is_demo === true });

    return (
        <Page
            title={month(today)}
            onRefresh={overview.refetch}
            action={
                <View style={{ flexDirection: "row" }}>
                    <NotificationBell />
                    <IconButton label={hidden ? tCommon("privacy.show") : tCommon("privacy.hide")} onPress={() => setHidden(!hidden)}>
                        {hidden ? <EyeOff size={22} color={colors.ink2} /> : <Eye size={22} color={colors.ink2} />}
                    </IconButton>
                </View>
            }
        >
            {user?.is_demo && <Notice tone="accent">{tDemo("title")} {demo.data && tDemo("body", { hours: demo.data.ttl_hours })}</Notice>}
            <DeletionBanner />
            <Loaded query={overview}>
                {(data) => (
                    <>
                        {data.recent.length === 0 ? <Welcome /> : !data.hasAccount && <FirstAccount />}
                        <Story summary={data.summary} breakdown={data.breakdown} budgets={data.budgets} range={`${day(range.start_date)} – ${day(range.end_date)}`} name={user?.name.split(" ")[0] ?? ""} />
                        {data.hasAccount && <Cash />}
                        {data.hasAccount && <TodaySheet today={today} />}
                        <Budgets budgets={data.budgets} today={today} />
                        <Sheet title={t("whereItWent.title")}><CategoryBars breakdown={data.breakdown} limit={TOP_CATEGORIES} /></Sheet>
                        {data.hasAccount && <DailySpending today={today} />}
                        <Sheet title={t("recent.title")} aside={<LinkButton label={t("recent.ledger")} onPress={() => router.navigate("/islemler")} />}>
                            {data.recent.length === 0 ? <Empty title={t("recent.empty")} /> : data.recent.map((entry) => <EntryRow key={entry.id} entry={entry} showDate />)}
                        </Sheet>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

/** Defteri boş olan kullanıcıyı kuruluma götürür. */
function Welcome() {
    const t = useTranslations("onboarding.banner");
    return (
        <Notice tone="accent">
            <View style={{ gap: 10 }}>
                <Text size="title" font="serif" accessibilityRole="header">{t("title")}</Text>
                <Text size="small" tone="ink2">{t("body")}</Text>
                <Button label={t("action")} onPress={() => router.push("/baslangic")} />
            </View>
        </Notice>
    );
}

/** Kaydı olup hesabı olmayan kullanıcı hesabını buradan açar. */
function FirstAccount() {
    const t = useTranslations("accounts");
    return (
        <Sheet>
            <Empty title={t("balances.emptyTitle")} hint={t("balances.emptyHint")} />
            <Button label={t("accountForm.createTitle")} onPress={() => router.push("/hesap-duzenle")} style={{ marginHorizontal: 16, marginBottom: 16 }} />
        </Sheet>
    );
}

/** Ayın hikâyesi: net toplam, tek cümle ve gelir/gider satırları. */
function Story({ summary, breakdown, budgets, range, name }: { summary: Summary; breakdown: CategoryBreakdown; budgets: Budget[]; range: string; name: string }) {
    const t = useTranslations("dashboard");
    const colors = useColors();
    const { money } = useFormat();
    const { currency } = summary;
    const bold = (chunks: React.ReactNode) => <Text font="strong">{chunks}</Text>;
    const amounts = { day: new Date().getDate(), income: money(summary.income, currency), expense: money(summary.expense, currency), b: bold };
    const top = breakdown.labels[0];
    const exceeded = budgets.filter((b) => budgetUsage(b).exceeded);
    const negative = minorOf(summary.balance) < 0;

    return (
        <View style={{ gap: 14 }}>
            <View style={{ gap: 4 }}>
                <Text size="small" tone="ink2">{name ? t("summary.monthNetNamed", { name, range }) : t("summary.monthNet", { range })}</Text>
                <Amount value={summary.balance} currency={currency} size="hero" font="serif" tone={negative ? "danger" : "ink"} numberOfLines={1} adjustsFontSizeToFit />
            </View>
            <Text tone="ink2" style={{ lineHeight: 24 }}>
                {minorOf(summary.income) === 0 && minorOf(summary.expense) === 0
                    ? t("story.empty")
                    : top
                      ? t.rich("story.flowWithTop", { ...amounts, category: top })
                      : t.rich("story.flow", amounts)}
                {exceeded.length > 0 && <Text tone="danger" font="strong"> {t("story.exceeded", { categories: exceeded.map((b) => b.category).join(", ") })}</Text>}
            </Text>
            <View>
                {(["income", "expense"] as const).map((kind) => (
                    <View key={kind} style={{ flexDirection: "row", justifyContent: "space-between", paddingVertical: 10, borderBottomWidth: 1, borderColor: kind === "income" ? colors.rule : colors.ink }}>
                        <Text tone="ink2">{t(`summary.${kind}`)}</Text>
                        <Amount value={summary[kind]} currency={currency} kind={kind} />
                    </View>
                ))}
            </View>
        </View>
    );
}

/** Eldeki para ve bir ay sonraki tahmini; ayın farkından ayrı, para birimleri toplanmadan. */
function Cash() {
    const t = useTranslations("web.dashboard");
    const forecast = useQuery({ queryKey: ["ledger", "cashflow", DAYS], queryFn: ({ signal }) => getData<Forecast[]>("/cashflow/forecast", { days: DAYS }, signal) });
    const rows = forecast.data?.filter((f) => f.has_account) ?? [];
    if (rows.length === 0) return null;
    const tone = (value: string) => (minorOf(value) < 0 ? "danger" : "ink");
    return (
        <Sheet>
            {rows.map((f) => (
                <View key={f.currency}>
                    <Line label={rows.length > 1 ? `${t("balance")} (${f.currency})` : t("balance")}><Amount value={f.start_balance} currency={f.currency} font="strong" tone={tone(f.start_balance)} /></Line>
                    <Line label={t("expected", { days: DAYS })}><Amount value={f.end_balance.after_cards} currency={f.currency} tone={tone(f.end_balance.after_cards)} /></Line>
                </View>
            ))}
            <View style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 4 }}>
                <Text size="small" tone="ink3">{t("balanceNote")}</Text>
                <LinkButton label={t("cashflow")} onPress={() => router.push("/nakit-akisi")} />
            </View>
        </Sheet>
    );
}

function Budgets({ budgets, today }: { budgets: Budget[]; today: string }) {
    const t = useTranslations("dashboard.budgets");
    const tList = useTranslations("budgets.list");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { money } = useFormat();
    if (budgets.length === 0) return null;

    return (
        <Sheet title={t("title")} aside={<LinkButton label={t("all")} onPress={() => router.push("/butceler")} />}>
            {budgets.map((budget) => {
                const usage = budgetUsage(budget);
                const name = budget.category ?? t("fallbackName");
                const left = money(fromMinor(Math.abs(usage.remaining)), budget.currency);
                return (
                    <View key={budget.id} style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 6, borderBottomWidth: 1, borderColor: colors.rule }}>
                        <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                            <Text numberOfLines={1} style={{ flexShrink: 1 }}>{name}</Text>
                            <Text size="small" font="strong" tone={usage.exceeded ? "danger" : "ink2"}>{usage.exceeded ? tList("exceededBy", { amount: left }) : tList("remaining", { amount: left })}</Text>
                        </View>
                        <Meter
                            percent={usage.percent}
                            label={t("usageLabel", { category: name })}
                            text={tCharts("budgetUsed", { percent: usage.percent })}
                            color={usage.exceeded ? colors.danger : usage.near ? colors.warn : colors.ink}
                            elapsed={periodProgress(budgetPeriod(budget), today)}
                        />
                    </View>
                );
            })}
        </Sheet>
    );
}
