import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { EmergencyFund } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Line, LinkButton, Loaded, Meter, Notice, Sheet, Text } from "@/ui";
import { Bars } from "@/ui/CategoryBars";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useCurrency } from "@/ui/useCurrency";
import { useWrite } from "@/ui/useWrite";

/** Sınıfı seçilmemiş gider bu paya (%) ulaşınca uyarılır; web'dekiyle aynı. */
const UNCLASSIFIED_WARNING = 20;

/** Fonun zorunlu giderleri kaç ay karşıladığı (ADR 0060). Bütün hesabı sunucu yapar. */
export default function EmergencyFundScreen() {
    const t = useTranslations("fund");
    const { currency, main, switcher } = useCurrency();
    const fund = useQuery({ queryKey: ["ledger", "emergency-fund", currency], queryFn: ({ signal }) => getData<EmergencyFund>("/emergency-fund", { currency }, signal) });
    return (
        <Page back title={t("title")} onRefresh={fund.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            {switcher}
            {/* Hedefler yalnızca ana para birimindedir. */}
            <Loaded query={fund}>{(data) => <FundView fund={data} canCreateGoal={currency === main} />}</Loaded>
            <Method paragraphs={t.raw("method") as string[]} />
        </Page>
    );
}

type Figures = NonNullable<EmergencyFund["figures"]>;

/** "4 ay 6 gün"; gizlilik modunda süre de gizlenir, tutarı ele verir. */
function useCovered() {
    const t = useTranslations("fund");
    const { hidden } = usePreferences();
    return (months: number, days: number) => (hidden ? "•••" : [(months > 0 || days === 0) && t("months", { count: months }), days > 0 && t("days", { count: days })].filter(Boolean).join(" "));
}

function FundView({ fund, canCreateGoal }: { fund: EmergencyFund; canCreateGoal: boolean }) {
    const t = useTranslations("fund");
    const { money, month } = useFormat();
    const { hidden } = usePreferences();
    const { currency, expense, figures: f, settings } = fund;
    const total = <Amount value={fund.fund} currency={currency} font="strong" />;
    return (
        <>
            {f === null ? (
                <>
                    <Notice tone="accent">{t("needsExpense")}</Notice>
                    <Sheet><Line last label={t("fund")} hint={fund.approximate ? t("approximate") : undefined}>{total}</Line></Sheet>
                </>
            ) : (
                <>
                    <Covers figures={f} />
                    <Sheet>
                        <Line label={t("fund")} hint={fund.approximate ? t("approximate") : undefined}>{total}</Line>
                        <Line last label={t("target", { months: settings.target_months })} hint={minorOf(f.missing) > 0 ? t("missing", { amount: money(f.missing, currency) }) : t("reached")}><Amount value={f.target} currency={currency} font="strong" /></Line>
                    </Sheet>
                    {expense.source === "records" && expense.unclassified_percent >= UNCLASSIFIED_WARNING && (
                        <Notice tone="accent">{hidden ? t("unclassifiedMasked") : t("unclassified", { percent: expense.unclassified_percent })}</Notice>
                    )}
                </>
            )}
            <Button variant="quiet" label={t("settings.title")} onPress={() => router.push({ pathname: "/acil-fon-ayar", params: { currency } })} />
            {f !== null && (
                <Sheet title={t("need.title")}>
                    <Line label={t("need.living")} hint={expense.source === "manual" ? t("need.manual") : t("need.average", { count: expense.months })}><Amount value={expense.monthly ?? 0} currency={currency} /></Line>
                    <Line label={t("need.loans")}><Amount value={fund.loan_installments} currency={currency} /></Line>
                    <Line last label={t("need.total")}><Amount value={f.monthly_need} currency={currency} font="strong" /></Line>
                </Sheet>
            )}
            {f !== null && minorOf(f.missing) > 0 && <Contribution figures={f} currency={currency} goalId={settings.goal_id} canCreateGoal={canCreateGoal} />}
            {expense.history.length > 1 && (
                <Sheet title={t("history.title")}>
                    {expense.change && <Text tone="ink2" style={{ padding: 16, paddingBottom: 6 }}>{t("history.change", { recent: money(expense.change.recent, currency), before: money(expense.change.before, currency) })}</Text>}
                    <Bars currency={currency} rows={expense.history.map((h) => ({ name: month(h.month), minor: minorOf(h.amount) }))} />
                </Sheet>
            )}
        </>
    );
}

function Covers({ figures: f }: { figures: Figures }) {
    const t = useTranslations("fund");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { hidden } = usePreferences();
    const covered = useCovered();
    const percent = tCharts("sharePercent", { value: f.percent });
    return (
        <View style={{ gap: 4 }}>
            <Text size="small" tone="ink2">{t("covers")}</Text>
            <Text size="hero" font="serif" numberOfLines={1} adjustsFontSizeToFit>{covered(f.covered_months, f.covered_days)}</Text>
            <Text size="small" tone="ink3">{t("coversNote")}</Text>
            {!hidden && (
                <View style={{ marginTop: 10, gap: 2 }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text size="small" tone="ink2" style={{ flexShrink: 1 }}>{t("progress")}</Text>
                        <Text size="small" font="strong">{percent}</Text>
                    </View>
                    <Meter percent={f.percent} label={t("progress")} text={percent} color={f.percent >= 100 ? colors.income : colors.ink} />
                </View>
            )}
        </View>
    );
}

/** Hedefe ne zaman ulaşılacağı ve bağlı hedef. */
function Contribution({ figures: f, currency, goalId, canCreateGoal }: { figures: Figures; currency: string; goalId: number | null; canCreateGoal: boolean }) {
    const t = useTranslations("fund");
    const tGoals = useTranslations("goals");
    const { money, month } = useFormat();
    const covered = useCovered();
    const { busy, act } = useWrite();

    const createGoal = async () => {
        if (!(await confirm(t("goal.confirm"), { yes: t("goal.create"), no: tGoals("form.cancel") }))) return;
        await act({ name: "goal", send: () => request("POST", "/emergency-fund/goal"), done: tGoals("toast.created"), failed: tGoals("toast.createFailed") });
    };

    return (
        <Sheet title={t("plan.title")}>
            <View style={{ padding: 16, gap: 10 }}>
                {minorOf(f.monthly_contribution) > 0 ? (
                    <>
                        <Text tone="ink2">
                            {t(`plan.monthly.${f.contribution_source}`, { amount: money(f.monthly_contribution, currency) })} {f.reached_on === null ? t("plan.tooFar") : t("plan.reached", { date: month(f.reached_on) })}
                        </Text>
                        {f.projection.map((p) => <Text key={p.months} tone="ink2">{t("plan.step", { months: p.months, amount: money(p.fund, currency), covered: covered(p.covered_months, p.covered_days) })}</Text>)}
                    </>
                ) : (
                    <Text tone="ink2">{t("plan.none")}</Text>
                )}
                {goalId !== null ? (
                    <LinkButton tone="accent" label={`${t("goal.linked")} ${t("goal.name")}`} onPress={() => router.push({ pathname: "/hedef", params: { id: goalId } })} />
                ) : (
                    canCreateGoal && <Button variant="quiet" label={t("goal.create")} busy={busy !== null} onPress={() => void createGoal()} />
                )}
            </View>
        </Sheet>
    );
}
