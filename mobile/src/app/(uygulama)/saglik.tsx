import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { FinancialHealth, HealthSnapshot } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { LinkButton, Loaded, Meter, Sheet, Text } from "@/ui";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { HEALTH_AMOUNTS, HEALTH_SCREENS, type HealthKey } from "@/utils/planning";

/** Puan, bileşenler, öneriler ve kayıtlı geçmiş (ADR 0061). Hesaplanamayan bileşen sıfır değil "veri yok" görünür. */
export default function FinancialHealthScreen() {
    const t = useTranslations("health");
    const health = useQuery({
        queryKey: ["ledger", "financial-health"],
        queryFn: async ({ signal }) => {
            const [now, history] = await Promise.all([getData<FinancialHealth>("/financial-health", undefined, signal), getData<HealthSnapshot[]>("/financial-health/history", undefined, signal)]);
            return { now, history };
        },
    });
    return (
        <Page back title={t("title")} onRefresh={health.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={health}>{({ now, history }) => <HealthView health={now} history={history} />}</Loaded>
            <Method paragraphs={t.raw("method") as string[]} />
        </Page>
    );
}

/** Puan metni; gizlilik modunda puan da gizlenir. */
function useScore() {
    const t = useTranslations("health");
    const { hidden } = usePreferences();
    return (score: number | null) => (score === null ? t("noData") : hidden ? "•••" : String(score));
}

function HealthView({ health: h, history }: { health: FinancialHealth; history: HealthSnapshot[] }) {
    const t = useTranslations("health");
    const { hidden } = usePreferences();
    const names = (keys: string[]) => keys.map((key) => (hidden ? "•••" : t(`component.${key as HealthKey}.name`)));
    return (
        <>
            <Score health={h} />
            {h.suggestions.length > 0 && (
                <Sheet title={t("suggestions")}>
                    <View style={{ paddingHorizontal: 16, paddingTop: 14, paddingBottom: 6, gap: 6 }}>
                        {(h.suggestions as HealthKey[]).map((key, i) => (
                            <View key={key}>
                                <Text tone="ink2">{i + 1}. {t(`component.${key}.suggestion`)}</Text>
                                <LinkButton tone="accent" label={t(`component.${key}.link`)} onPress={() => router.push(HEALTH_SCREENS[key])} />
                            </View>
                        ))}
                    </View>
                </Sheet>
            )}
            <Sheet title={t("components")}>
                {h.components.map((c) => <Component key={c.key} component={c} currency={h.currency} risky={h.risks.includes(c.key)} />)}
            </Sheet>
            {(["strengths", "risks"] as const).map(
                (group) =>
                    h[group].length > 0 && (
                        <Sheet key={group} title={t(group)}>
                            <View style={{ padding: 16, gap: 6 }}>{names(h[group]).map((name, i) => <Text key={i} tone="ink2">{name}</Text>)}</View>
                        </Sheet>
                    ),
            )}
            <History history={history} />
        </>
    );
}

function Score({ health: h }: { health: FinancialHealth }) {
    const t = useTranslations("health");
    const colors = useColors();
    const { hidden } = usePreferences();
    const score = useScore();
    const change = (months: number, points: number | null) => {
        if (points === null) return t("changeUnknown", { months });
        if (hidden) return t("changeMasked", { months });
        return t(points > 0 ? "changeUp" : points < 0 ? "changeDown" : "changeSame", { months, points: Math.abs(points) });
    };
    return (
        <View style={{ gap: 6 }}>
            <Text size="small" tone="ink2">{t("score")}</Text>
            {h.score === null ? (
                <>
                    <Text size="heading" font="serif">{t("insufficient")}</Text>
                    <Text tone="ink2">{t("insufficientHint")}</Text>
                </>
            ) : (
                <>
                    <Text size="hero" font="serif">{score(h.score)}<Text size="title" tone="ink3" font="serif"> / 100</Text></Text>
                    <Meter percent={h.score} label={t("score")} text={`${h.score} / 100`} color={colors.ink} />
                    <Text tone="ink2">{change(6, h.change_6_months)}</Text>
                    <Text tone="ink2">{change(12, h.change_12_months)}</Text>
                </>
            )}
            <Text size="small" tone="ink3">{[t("coverage", { percent: h.coverage_percent }), t("window", { count: h.months }), h.irregular_income && t("irregular")].filter(Boolean).join(" ")}</Text>
        </View>
    );
}

function Component({ component: c, currency, risky }: { component: FinancialHealth["components"][number]; currency: string; risky: boolean }) {
    const t = useTranslations("health");
    const colors = useColors();
    const { signed } = useFormat();
    const { hidden } = usePreferences();
    const score = useScore();
    const name = t(`component.${c.key}.name`);
    const values = Object.fromEntries(c.figures.map(({ name: key, value }) => [key, HEALTH_AMOUNTS.includes(key) ? signed(value, currency) : hidden ? "•••" : value]));
    return (
        <View style={{ padding: 16, gap: 4, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", alignItems: "baseline", justifyContent: "space-between", gap: 12 }}>
                <Text font="strong" style={{ flexShrink: 1 }}>{name}</Text>
                <Text font="strong" tone={c.score === null ? "ink3" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{score(c.score)}</Text>
            </View>
            {c.score !== null && <Meter percent={Math.max(c.score, 1)} label={name} text={`${c.score} / 100`} color={risky ? colors.danger : colors.ink} />}
            <Text tone="ink2">{c.missing_reason !== null ? t(`reason.${c.missing_reason}`) : t(`component.${c.key}.detail`, values)}</Text>
            <Text size="small" tone="ink3">{t(`component.${c.key}.about`)} {t("weight", { weight: c.weight })}</Text>
        </View>
    );
}

function History({ history }: { history: HealthSnapshot[] }) {
    const t = useTranslations("health");
    const colors = useColors();
    const { month } = useFormat();
    const score = useScore();
    return (
        <Sheet title={t("history.title")}>
            {history.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("history.empty")}</Text>}
            {history.map((snapshot) => (
                <View key={snapshot.month} style={{ paddingHorizontal: 16, paddingVertical: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text>{month(snapshot.month)}</Text>
                        <Text tone={snapshot.score === null ? "ink3" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{score(snapshot.score)}</Text>
                    </View>
                    {snapshot.score !== null && <Meter percent={snapshot.score} label={month(snapshot.month)} text={`${snapshot.score} / 100`} color={colors.ink} />}
                </View>
            ))}
        </Sheet>
    );
}
