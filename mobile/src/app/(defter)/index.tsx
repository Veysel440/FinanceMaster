import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Eye, EyeOff } from "@/ui/icons";
import React from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { budgetPeriod, budgetUsage, periodProgress } from "@shared/utils/budget.ts";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Budget, CategoryBreakdown, DemoStatus, PageMeta, Summary, Transaction } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Empty, IconButton, LinkButton, Loading, LoadFailed, Notice, Sheet, Text } from "@/ui";
import { EntryRow } from "@/ui/EntryRow";
import { Page } from "@/ui/Page";
import { isoDate } from "@/utils/format";

const TOP_CATEGORIES = 6;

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

    const { data, isPending, isError, refetch } = useQuery({
        queryKey: ["ledger", "overview", today],
        queryFn: async ({ signal }) => {
            const [summary, breakdown, budgets, recent] = await Promise.all([
                getData<Summary>("/reports/summary", range, signal),
                getData<CategoryBreakdown>("/reports/category-breakdown", range, signal),
                getData<Budget[]>("/budgets", undefined, signal),
                request<{ data: Transaction[]; meta: PageMeta }>("GET", "/transactions", { signal }),
            ]);
            return {
                summary,
                breakdown,
                // Yanıtta geçmiş ve gelecek ayların bütçeleri de vardır.
                budgets: budgets.filter((b) => periodProgress(budgetPeriod(b), today) !== undefined),
                recent: recent.data.slice(0, 6),
            };
        },
    });
    const demo = useQuery({ queryKey: ["demo-status"], queryFn: ({ signal }) => getData<DemoStatus>("/demo", undefined, signal), staleTime: 10 * 60_000, enabled: user?.is_demo === true });

    return (
        <Page
            title={month(today)}
            onRefresh={refetch}
            action={
                <IconButton label={hidden ? tCommon("privacy.show") : tCommon("privacy.hide")} onPress={() => setHidden(!hidden)}>
                    {hidden ? <EyeOff size={22} color={colors.ink2} /> : <Eye size={22} color={colors.ink2} />}
                </IconButton>
            }
        >
            {user?.is_demo && <Notice tone="accent">{tDemo("title")} {demo.data && tDemo("body", { hours: demo.data.ttl_hours })}</Notice>}
            {isPending && <Loading />}
            {isError && !data && <LoadFailed onRetry={() => void refetch()} />}
            {data && (
                <>
                    <Story summary={data.summary} breakdown={data.breakdown} budgets={data.budgets} range={`${day(range.start_date)} – ${day(range.end_date)}`} name={user?.name.split(" ")[0] ?? ""} />
                    <Budgets budgets={data.budgets} />
                    <Categories breakdown={data.breakdown} currency={data.summary.currency} />
                    <Sheet title={t("recent.title")} aside={<LinkButton label={t("recent.ledger")} onPress={() => router.navigate("/islemler")} />}>
                        {data.recent.length === 0 ? <Empty title={t("recent.empty")} /> : data.recent.map((entry) => <EntryRow key={entry.id} entry={entry} showDate />)}
                    </Sheet>
                </>
            )}
        </Page>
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

function Budgets({ budgets }: { budgets: Budget[] }) {
    const t = useTranslations("dashboard.budgets");
    const tList = useTranslations("budgets.list");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { money } = useFormat();
    const { hidden } = usePreferences();
    if (budgets.length === 0) return null;

    return (
        <Sheet title={t("title")}>
            {budgets.map((budget) => {
                const usage = budgetUsage(budget);
                const name = budget.category ?? t("fallbackName");
                const left = money(Math.abs(usage.remaining) / 100, budget.currency);
                return (
                    <View key={budget.id} style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                        <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                            <Text numberOfLines={1} style={{ flexShrink: 1 }}>{name}</Text>
                            <Text size="small" font="strong" tone={usage.exceeded ? "danger" : "ink2"}>{usage.exceeded ? tList("exceededBy", { amount: left }) : tList("remaining", { amount: left })}</Text>
                        </View>
                        {/* Gizlilik modunda doluluk oranı da tutarı ele verir. */}
                        {!hidden && (
                            <View
                                accessible
                                accessibilityRole="progressbar"
                                accessibilityLabel={t("usageLabel", { category: name })}
                                accessibilityValue={{ text: tCharts("budgetUsed", { percent: usage.percent }) }}
                                style={{ height: 8, borderRadius: 2, backgroundColor: colors.paper2, overflow: "hidden" }}
                            >
                                <View style={{ height: 8, width: `${Math.min(usage.percent, 100)}%`, backgroundColor: usage.exceeded ? colors.danger : usage.near ? colors.warn : colors.ink }} />
                            </View>
                        )}
                    </View>
                );
            })}
        </Sheet>
    );
}

function Categories({ breakdown, currency }: { breakdown: CategoryBreakdown; currency: string }) {
    const t = useTranslations("dashboard.whereItWent");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { money } = useFormat();
    const { hidden } = usePreferences();
    // İadesi giderini geçen kategori pay olarak gösterilemez (ADR 0071).
    const rows = breakdown.labels.map((name, i) => ({ name, minor: minorOf(breakdown.data[i]) })).filter((r) => r.minor > 0);
    const rest = rows.slice(TOP_CATEGORIES).reduce((sum, r) => sum + r.minor, 0);
    const shown = [...rows.slice(0, TOP_CATEGORIES), ...(rest > 0 ? [{ name: tCharts("other"), minor: rest }] : [])];
    const largest = Math.max(...shown.map((r) => r.minor), 1);

    return (
        <Sheet title={t("title")}>
            {shown.length === 0 && <Empty title={tCharts("categoryEmptyTitle")} hint={tCharts("categoryEmptyHint")} />}
            {shown.map((row) => (
                <View key={row.name} style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 6, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text numberOfLines={1} style={{ flexShrink: 1 }}>{row.name}</Text>
                        <Text style={{ fontVariant: ["tabular-nums"] }}>{money(row.minor / 100, currency)}</Text>
                    </View>
                    {!hidden && <View style={{ height: 6, width: `${(row.minor * 100) / largest}%`, minWidth: 2, borderRadius: 1, backgroundColor: colors.ink }} />}
                </View>
            ))}
        </Sheet>
    );
}
