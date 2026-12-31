import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import React from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { shiftMonth } from "@shared/utils/calendar.ts";
import { budgetPeriod, budgetTotals, budgetUsage, periodProgress } from "@shared/utils/budget.ts";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Budget, BudgetPeriod, BudgetRollover } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, Line, LinkButton, Loaded, Meter, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { daysUntilNext } from "@/utils/budgetPeriod";
import { isoDate } from "@/utils/format";

export default function Budgets() {
    const t = useTranslations("budgets");
    const tPeriod = useTranslations("budgetRules.period");
    const tMobile = useTranslations("mobile.budgets");
    const { month: monthName } = useFormat();
    const { hidden } = usePreferences();
    const budgets = useQuery({ queryKey: ["ledger", "budgets"], queryFn: ({ signal }) => getData<Budget[]>("/budgets", undefined, signal) });
    const current = useQuery({ queryKey: ["ledger", "budget-period"], queryFn: ({ signal }) => getData<BudgetPeriod>("/budget-periods/current", undefined, signal) });
    const period = current.data;
    const today = isoDate(new Date());

    return (
        <Page back title={t("header.title")} onRefresh={() => Promise.all([budgets.refetch(), current.refetch()])}>
            <Button label={t("form.titleNew")} onPress={() => router.push("/butce")} />
            <LinkButton label={tPeriod("change")} onPress={() => router.push("/butce-donemi")} />
            {period && budgets.data && <CopyPrevious budgets={budgets.data} period={period} />}
            {/* Takvim ayında aynı toplamlar Özet'te zaten var. */}
            {period && period.move_range !== null && <PeriodTotals period={period} today={today} />}
            <Loaded query={budgets}>
                {(data) =>
                    data.length === 0 ? (
                        <Sheet><Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} /></Sheet>
                    ) : (
                        <>
                            {[...new Set(data.map((b) => b.month.slice(0, 7)))].sort().reverse().map((month) => (
                                <Sheet key={month} title={monthName(month)}>
                                    <Month budgets={data.filter((b) => b.month.startsWith(month))} today={today} salary={period !== undefined && period.move_range !== null} />
                                </Sheet>
                            ))}
                            {!hidden && <Text size="small" tone="ink3">{tMobile("legend")}</Text>}
                        </>
                    )
                }
            </Loaded>
            {budgets.data && period && <IdleRollovers budgets={budgets.data} month={period.month} />}
        </Page>
    );
}

/** Önceki dönemde olup bu dönemde olmayan bütçeleri aynı tutarla ekler. */
function CopyPrevious({ budgets, period }: { budgets: Budget[]; period: BudgetPeriod }) {
    const t = useTranslations("web.budgets");
    const tPeriod = useTranslations("budgetRules.period");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    const of = (month: string) => budgets.filter((b) => b.month.startsWith(month)).map((b) => b.category_id);
    const existing = of(period.month);
    const count = of(shiftMonth(period.month, -1)).filter((id) => !existing.includes(id)).length;
    if (count === 0) return null;
    const copy = () =>
        act({
            name: "copy",
            send: () => request<{ message: string }>("POST", "/budgets/copy", { body: { month: period.month } }),
            done: ({ message }) => message,
            failed: tError("failed"),
        });
    return <Button variant="quiet" label={period.move_range === null ? t("copy", { count }) : tPeriod("copy", { count })} busy={busy !== null} onPress={() => void copy()} />;
}

/** Maaş döneminin geliri, gideri ve yeni döneme kalan gün. */
function PeriodTotals({ period: { totals, end }, today }: { period: BudgetPeriod; today: string }) {
    const t = useTranslations("budgetRules.period");
    return (
        <Sheet title={t("totals")} aside={<Text size="small" tone="ink3">{t("untilNext", { count: daysUntilNext(today, end) })}</Text>}>
            <Line label={t("income")}><Amount value={totals.income} currency={totals.currency} kind="income" /></Line>
            <Line label={t("expense")}><Amount value={totals.expense} currency={totals.currency} kind="expense" /></Line>
            <Line label={t("net")} last><Amount value={totals.net} currency={totals.currency} font="strong" tone={minorOf(totals.net) < 0 ? "danger" : "ink"} /></Line>
        </Sheet>
    );
}

/** Bu dönemde bütçesi olmayan kategoride devir kuralı kalmış olabilir; buradan kaldırılır. */
function IdleRollovers({ budgets, month }: { budgets: Budget[]; month: string }) {
    const t = useTranslations("budgetRules.rollover");
    const tList = useTranslations("budgets.list");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    const rules = useQuery({ queryKey: ["ledger", "budget-rollovers"], queryFn: ({ signal }) => getData<BudgetRollover[]>("/budget-rollovers", undefined, signal) });
    const idle = (rules.data ?? []).filter((r) => !budgets.some((b) => b.month === month && b.category_id === r.category_id));
    if (idle.length === 0) return null;
    return (
        <Sheet title={t("idleTitle")}>
            <View style={{ padding: 16, gap: 8 }}>
                <Text size="small" tone="ink2">{t("idleNote")}</Text>
                {idle.map((r) => {
                    const name = r.category ?? tList("budgetFallback");
                    const remove = () => busy === null && void act({ name: `idle-${r.category_id}`, send: () => request("DELETE", `/budget-rollovers/${r.category_id}`), done: t("removed"), failed: tError("failed") });
                    return (
                        <View key={r.category_id} style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 12 }}>
                            <Text style={{ flexShrink: 1 }}>{name}</Text>
                            <LinkButton tone="danger" label={t("remove")} spoken={`${t("remove")}: ${name}`} onPress={remove} />
                        </View>
                    );
                })}
            </View>
        </Sheet>
    );
}

function Month({ budgets, today, salary }: { budgets: Budget[]; today: string; salary: boolean }) {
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
            {budgets.map((b) => <Row key={b.id} budget={b} elapsed={periodProgress(period, today)} salary={salary} />)}
        </>
    );
}

function Row({ budget, elapsed, salary }: { budget: Budget; elapsed?: number; salary: boolean }) {
    const t = useTranslations("budgets.list");
    const tCharts = useTranslations("common.charts");
    const tPace = useTranslations("web.budgets");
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
                {usage.exceeded ? <Tag tone="danger">{t("exceededTag")}</Tag> : usage.near ? <Tag tone="warn">{t("nearTag")}</Tag> : budget.pace?.fast ? <Tag tone="accent">{tPace("paceTag")}</Tag> : null}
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
            {budget.pace && <Pace pace={budget.pace} currency={budget.currency} salary={salary} />}
            {budget.rollover && <Rollover budget={budget} rollover={budget.rollover} />}
        </Pressable>
    );
}

/** Süren dönemde: bu hızla dönem sonu, günde harcanabilecek ve ileri tarihli tutar. */
function Pace({ pace, currency, salary }: { pace: NonNullable<Budget["pace"]>; currency: string; salary: boolean }) {
    const t = useTranslations("web.budgets");
    const tRules = useTranslations("budgetRules");
    const { money } = useFormat();
    const projected = { amount: money(pace.projected, currency) };
    return (
        <Text size="small" tone="ink3">
            <Text size="small" tone={pace.fast ? "accent" : "ink3"}>{salary ? tRules("period.pace", projected) : t("pace", projected)}</Text>
            {minorOf(pace.daily_left) > 0 && ` · ${t("dailyLeft", { amount: money(pace.daily_left, currency) })}`}
            {minorOf(pace.upcoming) > 0 && `\n${tRules("upcoming", { amount: money(pace.upcoming, currency) })}`}
        </Text>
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
