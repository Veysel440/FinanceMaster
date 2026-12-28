import { keepPreviousData, useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import { useMemo, useState } from "react";
import { View } from "react-native";
import { Circle, Path } from "react-native-svg";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { RecurringRule, Scenario, ScenarioChange } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, IconButton, Line, LinkButton, LinkRow, Loaded, Notice, Segments, Sheet, Tag, Text } from "@/ui";
import { Legend } from "@/ui/Columns";
import { DayChart } from "@/ui/DayChart";
import { Pencil } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { isOnce, KIND_FIELDS, monthlyRows } from "@/utils/scenario";
import { VERDICT_TONES } from "./senaryolar";

const RANGES = ["6", "12", "24"] as const;

/** Tek senaryo (ADR 0035): sonucu planla karşılaştırır. Bütün tutarları sunucu hesaplar. */
export default function ScenarioScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("scenarios");
    const colors = useColors();
    const [months, setMonths] = useState<(typeof RANGES)[number]>("12");
    const page = useQuery({
        queryKey: ["ledger", "scenarios", id, months],
        queryFn: async ({ signal }) => {
            const [scenario, rules] = await Promise.all([
                getData<Scenario>(`/scenarios/${encodeURIComponent(id)}`, { months }, signal),
                getData<RecurringRule[]>("/recurring-rules", undefined, signal),
            ]);
            return { scenario, rules };
        },
        placeholderData: keepPreviousData,
    });
    const name = page.data?.scenario.name;

    return (
        <Page
            back
            title={name ?? t("title")}
            onRefresh={page.refetch}
            action={
                name !== undefined && (
                    <IconButton label={t("form.rename")} onPress={() => router.push({ pathname: "/senaryo-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                )
            }
        >
            <Loaded query={page}>
                {({ scenario, rules }) => (
                    <>
                        {scenario.result === null || scenario.plan === null ? (
                            <Notice tone="accent">{t("list.noForecast")}</Notice>
                        ) : (
                            <>
                                <Segments label={t("range.label")} value={months} onChange={setMonths} options={RANGES.map((count) => ({ value: count, label: t("range.months", { count }) }))} />
                                <Result scenario={scenario} />
                                <Comparison scenario={scenario} />
                                <Impact scenario={scenario} />
                            </>
                        )}
                        <Changes scenario={scenario} rules={rules} />
                        <Sheet title={t("method.title")}>
                            <View style={{ padding: 16, gap: 10 }}>
                                {(["body", "limits", "safe"] as const).map((note) => <Text key={note} size="small" tone="ink2">{t(`method.${note}`)}</Text>)}
                            </View>
                        </Sheet>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Result({ scenario: { plan, result, difference, currency } }: { scenario: Scenario }) {
    const t = useTranslations("scenarios");
    const { signed, date } = useFormat();
    if (plan === null || result === null) return null;
    const strong = (value: string, danger = false) => <Text font="strong" tone={danger ? "danger" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{value}</Text>;
    const inPlan = (amount: string) => `${t("result.plan")}: ${signed(amount, currency)}`;
    const end = result.points?.at(-1)?.date;

    return (
        <Sheet>
            <View style={{ padding: 16, gap: 8 }}>
                <Tag tone={VERDICT_TONES[result.verdict]}>{t(`verdict.${result.verdict}.tag`)}</Tag>
                <Text>{t(`verdict.${result.verdict}.body`, { date: result.first_negative_on ? date(result.first_negative_on) : "" })}</Text>
                {result.first_negative_on && plan.first_negative_on && <Text size="small" tone="ink2">{t("verdict.planShort", { date: date(plan.first_negative_on) })}</Text>}
            </View>
            <Line label={t("result.end")} hint={inPlan(plan.end_balance)}>{strong(signed(result.end_balance, currency))}</Line>
            <Line label={t("result.diff")} hint={end && t("result.endOn", { date: date(end) })}>{strong(signed(difference ?? 0, currency, true))}</Line>
            <Line last label={t("result.lowest")} hint={`${date(result.lowest.date)} · ${inPlan(plan.lowest.balance)}`}>{strong(signed(result.lowest.balance, currency), minorOf(result.lowest.balance) < 0)}</Line>
        </Sheet>
    );
}

/** Plan ve senaryo bakiyeleri: iki çizgi ve ay ay tablo. */
function Comparison({ scenario }: { scenario: Scenario }) {
    const t = useTranslations("scenarios");
    const tCharts = useTranslations("common.charts");
    const tMobile = useTranslations("mobile.chart");
    const colors = useColors();
    const { signed, date, shortDay } = useFormat();
    const { hidden } = usePreferences();
    const [open, setOpen] = useState(false);
    const { currency } = scenario;
    const points = useMemo(
        () => (scenario.result?.points ?? []).map((p, i) => ({ date: p.date, scenario: minorOf(p.expected), plan: minorOf(scenario.plan?.points?.[i]?.expected) })),
        [scenario],
    );
    const series = useMemo(() => [points.map((p) => p.scenario), points.map((p) => p.plan)], [points]);
    const rows = useMemo(() => monthlyRows(points), [points]);
    if (points.length === 0) return null;

    const amount = (minor: number, plus = false) => signed(fromMinor(minor), currency, plus);
    const spoken = (p: (typeof points)[number]) => `${date(p.date)}: ${t("chart.scenario")} ${amount(p.scenario)}, ${t("plan")} ${amount(p.plan)}`;
    return (
        <Sheet title={t("chart.title")}>
            {hidden ? (
                <Text tone="ink2" style={{ padding: 16 }}>{tCharts("hidden")}</Text>
            ) : (
                <>
                    <DayChart
                        series={series}
                        currency={currency}
                        label={`${t("chart.caption")}. ${rows.map(spoken).join("; ")}`}
                        endLabel={date(points[points.length - 1].date)}
                        header={(picked) =>
                            picked === null ? (
                                <Text size="small" tone="ink3">{tMobile("pickDay")}</Text>
                            ) : (
                                <>
                                    <Text font="strong">{date(points[picked].date)}: {amount(points[picked].scenario)}</Text>
                                    <Text size="small" tone="ink2">{t("plan")} {amount(points[picked].plan)} · {t("chart.diff")} {amount(points[picked].scenario - points[picked].plan, true)}</Text>
                                </>
                            )
                        }
                    >
                        {(chart, picked) => (
                            <>
                                <Path d={chart.line(series[1])} fill="none" stroke={colors.ink3} strokeWidth={2} strokeDasharray="4 5" strokeLinejoin="round" />
                                <Path d={chart.line(series[0])} fill="none" stroke={colors.accent} strokeWidth={2} strokeLinejoin="round" />
                                {picked !== null && [colors.accent, colors.ink3].map((color, i) => <Circle key={color} cx={chart.x(picked)} cy={chart.y(series[i][picked])} r={5} fill={color} stroke={colors.sheet} strokeWidth={1.5} />)}
                            </>
                        )}
                    </DayChart>
                    <Legend items={[{ color: colors.accent, label: t("chart.scenario") }, { color: colors.ink3, label: t("plan"), dashed: true }]} />
                    <View style={{ paddingHorizontal: 16 }}><LinkButton label={t("chart.table")} expanded={open} onPress={() => setOpen(!open)} /></View>
                    {open &&
                        rows.map((p) => (
                            <View key={p.date} accessible accessibilityLabel={spoken(p)} style={{ paddingHorizontal: 16, paddingVertical: 8, borderTopWidth: 1, borderColor: colors.rule, flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                                <Text size="small" tone="ink2">{shortDay(p.date)} {p.date.slice(0, 4)}</Text>
                                <View style={{ alignItems: "flex-end" }}>
                                    <Text size="small" font="strong" tone={p.scenario < 0 ? "danger" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{amount(p.scenario)}</Text>
                                    <Text size="small" tone="ink3" style={{ fontVariant: ["tabular-nums"] }}>{t("result.plan")} {amount(p.plan)}</Text>
                                </View>
                            </View>
                        ))}
                </>
            )}
        </Sheet>
    );
}

function Impact({ scenario: { impact, currency } }: { scenario: Scenario }) {
    const t = useTranslations("scenarios.impact");
    const { signed, percent: number } = useFormat();
    const { hidden } = usePreferences();
    if (!impact) return null;
    const { goals, emergency_fund: fund } = impact;
    const fits = goals && (goals.enough_before ? (goals.enough_after ? "both" : "lost") : goals.enough_after ? "gained" : "none");
    const strong = (value: string) => <Text font="strong" style={{ fontVariant: ["tabular-nums"] }}>{value}</Text>;

    return (
        <Sheet title={t("title")}>
            <Line label={t("monthly")}>{strong(signed(impact.monthly_difference, currency, true))}</Line>
            <Line label={t("left")} hint={t("before", { value: signed(impact.monthly_left_before, currency) })}>{strong(signed(impact.monthly_left_after, currency))}</Line>
            <View style={{ padding: 16, gap: 8 }}>
                {minorOf(impact.saved) > 0 && <Text tone="ink2">{t("saved", { amount: signed(impact.saved, currency) })}</Text>}
                {fits && goals && <Text tone="ink2">{t(`goals.${fits}`, { count: goals.count, amount: signed(goals.monthly_needed, currency) })}</Text>}
                <Text tone="ink2">{t("fund", { before: signed(fund.before, currency), after: signed(fund.after, currency) })}</Text>
                {!hidden && fund.months_before !== null && fund.months_after !== null && <Text tone="ink2">{t("covers", { before: number(String(fund.months_before)), after: number(String(fund.months_after)) })}</Text>}
                <Text size="small" tone="ink3">{t("assumptions")}</Text>
            </View>
        </Sheet>
    );
}

function Changes({ scenario, rules }: { scenario: Scenario; rules: RecurringRule[] }) {
    const t = useTranslations("scenarios.change");
    const { signed } = useFormat();
    const open = (change?: number) => router.push({ pathname: "/senaryo-degisiklik", params: { id: scenario.id, change } });
    return (
        <>
            <Sheet title={t("listTitle")}>
                {scenario.changes.length === 0 && <Empty title={t("empty")} />}
                {scenario.changes.map((change) => {
                    const rule = rules.find((r) => r.id === change.recurring_rule_id);
                    const ruleName = rule && (rule.description || rule.category);
                    const effect = change.effect === null ? 0 : minorOf(change.effect);
                    return (
                        <LinkRow
                            key={change.id}
                            label={change.label || ruleName || t(`kinds.${change.kind}`)}
                            onPress={() => open(change.id)}
                            below={<ChangeDetail change={change} ruleName={ruleName} currency={scenario.currency} forecast={scenario.result !== null} />}
                        >
                            {effect !== 0 && <Text size="small" accessibilityLabel={`${t("effect")}: ${signed(fromMinor(effect), scenario.currency, true)}`} style={{ fontVariant: ["tabular-nums"] }}>{signed(fromMinor(effect), scenario.currency, true)}</Text>}
                        </LinkRow>
                    );
                })}
            </Sheet>
            <Button variant="quiet" label={t("createTitle")} onPress={() => open()} />
        </>
    );
}

function ChangeDetail({ change, ruleName, currency, forecast }: { change: ScenarioChange; ruleName?: string; currency: string; forecast: boolean }) {
    const t = useTranslations("scenarios");
    const { money, date } = useFormat();
    const { kind } = change;
    const orphan = KIND_FIELDS[kind].includes("rule") && change.recurring_rule_id === null;
    const parts = [
        (change.label || ruleName) && t(`change.kinds.${kind}`),
        change.label && ruleName,
        change.amount && money(change.amount, currency),
        change.percent !== null && t(change.direction === "down" ? "change.decrease" : "change.increase", { percent: change.percent }),
        t(isOnce(kind) ? "change.on" : "change.from", { date: date(change.starts_on) }),
        change.months !== null && t("change.forMonths", { count: change.months }),
    ].filter(Boolean);
    const max = change.max_amount;

    return (
        <>
            <Text size="small" tone="ink3">{parts.join(" · ")}</Text>
            {orphan ? (
                <Text size="small" tone="danger">{t("change.ruleDeleted")}</Text>
            ) : (
                forecast && change.effect !== null && minorOf(change.effect) === 0 && <Text size="small" tone="ink2">{t("change.noEffect")}</Text>
            )}
            {max !== null && (
                <Text size="small" tone="ink2">
                    {minorOf(max) === 0 ? t("limits.maxZero") : t(isOnce(kind) ? "limits.maxOnce" : "limits.maxMonthly", { amount: money(max, currency) })}
                    {isOnce(kind) && ` ${change.earliest_on ? t("limits.earliest", { date: date(change.earliest_on) }) : t("limits.never")}`}
                </Text>
            )}
        </>
    );
}
