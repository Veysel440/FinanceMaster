import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import React from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { budgetPeriod, budgetTotals, budgetUsage, periodProgress } from "@shared/utils/budget.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { Budget } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Loaded, Meter, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { isoDate } from "@/utils/format";

export default function Budgets() {
    const t = useTranslations("budgets");
    const tMobile = useTranslations("mobile.budgets");
    const { month: monthName } = useFormat();
    const { hidden } = usePreferences();
    const budgets = useQuery({ queryKey: ["ledger", "budgets"], queryFn: ({ signal }) => getData<Budget[]>("/budgets", undefined, signal) });
    const today = isoDate(new Date());

    return (
        <Page back title={t("header.title")} onRefresh={budgets.refetch}>
            <Button label={t("form.titleNew")} onPress={() => router.push("/butce")} />
            <Loaded query={budgets}>
                {(data) =>
                    data.length === 0 ? (
                        <Sheet><Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} /></Sheet>
                    ) : (
                        <>
                            {[...new Set(data.map((b) => b.month.slice(0, 7)))].sort().reverse().map((month) => (
                                <Sheet key={month} title={monthName(month)}>
                                    <Month budgets={data.filter((b) => b.month.startsWith(month))} today={today} />
                                </Sheet>
                            ))}
                            {!hidden && <Text size="small" tone="ink3">{tMobile("legend")}</Text>}
                        </>
                    )
                }
            </Loaded>
        </Page>
    );
}

function Month({ budgets, today }: { budgets: Budget[]; today: string }) {
    const colors = useColors();
    const { money, signed, shortDay } = useFormat();
    const period = budgetPeriod(budgets[0]);
    return (
        <>
            <View style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 2, borderBottomWidth: 1, borderColor: colors.rule }}>
                {budgetTotals(budgets).map((sum) => (
                    <Text key={sum.currency} tone="ink2" style={{ fontVariant: ["tabular-nums"] }}>
                        {signed(fromMinor(sum.spent), sum.currency)} / {money(fromMinor(sum.limit), sum.currency)}
                    </Text>
                ))}
                <Text size="small" tone="ink3">{shortDay(period.start)} – {shortDay(period.end)}</Text>
            </View>
            {budgets.map((b) => <Row key={b.id} budget={b} elapsed={periodProgress(period, today)} />)}
        </>
    );
}

function Row({ budget, elapsed }: { budget: Budget; elapsed?: number }) {
    const t = useTranslations("budgets.list");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { signed } = useFormat();
    const usage = budgetUsage(budget);
    const name = budget.category ?? t("budgetFallback");
    const amount = (minor: number) => signed(fromMinor(minor), budget.currency);
    const left = { amount: amount(Math.abs(usage.remaining)) };

    return (
        <Pressable
            accessibilityRole="button"
            accessibilityHint={t("editSr", { name })}
            onPress={() => router.push({ pathname: "/butce", params: { id: budget.id } })}
            style={({ pressed }) => ({ paddingHorizontal: 16, paddingVertical: 14, gap: 6, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12 }}>
                <Text font="strong" numberOfLines={1} style={{ flexShrink: 1 }}>{name}</Text>
                {usage.exceeded ? <Tag tone="danger">{t("exceededTag")}</Tag> : usage.near ? <Tag tone="warn">{t("nearTag")}</Tag> : null}
            </View>
            <Meter
                percent={usage.percent}
                label={t("usageLabel", { name })}
                text={tCharts("budgetUsed", { percent: usage.percent })}
                color={usage.exceeded ? colors.danger : usage.near ? colors.warn : colors.ink}
                elapsed={elapsed}
            />
            <Text size="small" tone="ink2">{t.rich("spentOfLimit", { spent: amount(usage.spent), limit: amount(usage.limit), ink: (c) => <Text size="small">{c}</Text> })}</Text>
            <Text size="small" font="strong" tone={usage.exceeded ? "danger" : "ink2"}>{usage.exceeded ? t("exceededBy", left) : t("remaining", left)}</Text>
            {budget.rollover && <Rollover budget={budget} rollover={budget.rollover} />}
        </Pressable>
    );
}

/** Sınırın devirle nasıl oluştuğu: "1.000 ₺ + 250 ₺ devir". */
function Rollover({ budget, rollover }: { budget: Budget; rollover: NonNullable<Budget["rollover"]> }) {
    const t = useTranslations("budgets.rollover");
    const { money } = useFormat();
    const carried = minorOf(rollover.carried);
    const parts = { amount: money(budget.amount, budget.currency), carried: money(rollover.carried, budget.currency), ink: (c: React.ReactNode) => <Text size="small">{c}</Text> };
    return (
        <Text size="small" tone="ink3">
            {carried === 0 ? t("zero") : t.rich(carried > 0 ? "plus" : "minus", parts)}
            {rollover.provisional && ` (${t("provisional")})`}
            {minorOf(rollover.available) <= 0 && <Text size="small" tone="danger"> {t("spentUp")}</Text>}
        </Text>
    );
}
