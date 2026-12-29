import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { EmergencyFund, FinancialHealth, InsightPage, SpendingPlan } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { insightText } from "@/utils/planning";
import { Amount, LinkRow, Loaded, Sheet, Text } from "./index";

/** Özetin "Bugün" bölümü: günlük limit, sağlık puanı, acil durum fonu ve öne çıkan içgörü; her satır kendi sayfasını açar. */
export function TodaySheet({ today }: { today: string }) {
    const t = useTranslations("today");
    const summary = useQuery({
        queryKey: ["ledger", "today", today],
        queryFn: async ({ signal }) => {
            const [plan, health, fund, insights] = await Promise.all([
                getData<SpendingPlan>("/spending-plan", undefined, signal),
                getData<FinancialHealth>("/financial-health", undefined, signal),
                getData<EmergencyFund>("/emergency-fund", undefined, signal),
                request<InsightPage>("GET", "/insights", { query: { per_page: 1 }, signal }),
            ]);
            return { plan, health, fund, insight: insights.data[0] ?? null };
        },
    });
    return <Sheet title={t("title")}><Loaded query={summary}>{(data) => <Rows {...data} />}</Loaded></Sheet>;
}

function Rows({ plan, health, fund, insight }: { plan: SpendingPlan; health: FinancialHealth; fund: EmergencyFund; insight: InsightPage["data"][number] | null }) {
    const t = useTranslations("today");
    const tPlan = useTranslations("plan");
    const tHealth = useTranslations("health");
    const tFund = useTranslations("fund");
    const { day } = useFormat();
    const { hidden } = usePreferences();
    const p = plan.plan;
    const f = fund.figures;
    return (
        <>
            {p ? (
                <LinkRow label={t("daily")} detail={p.critical_on === null ? tPlan("dailyNote", { days: p.days_left }) : t("critical", { date: day(p.critical_on) })} onPress={() => router.push("/harcama-plani")}>
                    <Amount value={p.daily_limit} currency={plan.currency} font="strong" tone={p.critical_on === null ? "ink" : "danger"} />
                </LinkRow>
            ) : (
                <LinkRow label={tPlan("title")} detail={t(plan.status === "no_account" ? "no_account" : "needs_period")} onPress={() => router.push("/harcama-plani")} />
            )}
            <LinkRow label={tHealth("title")} detail={health.score === null ? t("healthMissing") : undefined} onPress={() => router.push("/saglik")}>
                {health.score !== null && <Text font="strong" style={{ fontVariant: ["tabular-nums"] }}>{hidden ? "•••" : health.score} / 100</Text>}
            </LinkRow>
            <LinkRow label={tFund("title")} detail={f === null ? t("fundMissing") : hidden ? t("fundMasked") : t("fundCovers", { months: f.covered_months, days: f.covered_days })} onPress={() => router.push("/acil-fon")}>
                {f !== null && <Amount value={fund.fund} currency={fund.currency} font="strong" />}
            </LinkRow>
            <LinkRow label={t("insight")} detail={insight === null ? t("insightNone") : insightText(insight.title, hidden)} onPress={() => router.push("/icgoruler")} />
        </>
    );
}
