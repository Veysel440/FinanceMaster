import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { Scenario } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, LinkRow, Loaded, Sheet, Tag, Text } from "@/ui";
import { Page } from "@/ui/Page";

/** Listede karşılaştırılan dönem (ay). */
const MONTHS = 12;

type Outlook = NonNullable<Scenario["result"]>;

export const VERDICT_TONES = { ok: "income", tight: "accent", short: "danger" } as const;

/** Senaryolar (ADR 0035): "ya olursa" soruları, mevcut planla yan yana. Hiçbir gerçek kayıt değişmez. */
export default function Scenarios() {
    const t = useTranslations("scenarios");
    const list = useQuery({ queryKey: ["ledger", "scenarios"], queryFn: ({ signal }) => getData<Scenario[]>("/scenarios", undefined, signal) });

    return (
        <Page back title={t("title")} onRefresh={list.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button label={t("form.title")} onPress={() => router.push("/senaryo-duzenle")} />
            <Loaded query={list}>
                {(scenarios) =>
                    scenarios.length === 0 ? (
                        <Sheet><Empty title={t("list.emptyTitle")} hint={t("list.emptyHint")} /></Sheet>
                    ) : (
                        [...new Set(scenarios.map((s) => s.currency))].map((currency) => <Group key={currency} currency={currency} scenarios={scenarios.filter((s) => s.currency === currency)} />)
                    )
                }
            </Loaded>
        </Page>
    );
}

function Group({ currency, scenarios }: { currency: string; scenarios: Scenario[] }) {
    const t = useTranslations("scenarios");
    const colors = useColors();
    const plan = scenarios.find((s) => s.plan !== null)?.plan;
    return (
        <Sheet title={t("list.title", { currency })} aside={<Text size="small" tone="ink3">{t("list.horizon", { months: MONTHS })}</Text>}>
            {plan && (
                <View style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 4, backgroundColor: colors.paper2, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                        <Text font="strong">{t("plan")}</Text>
                        <Tag tone={VERDICT_TONES[plan.verdict]}>{t(`verdict.${plan.verdict}.tag`)}</Tag>
                    </View>
                    <Figures outlook={plan} currency={currency} />
                </View>
            )}
            {scenarios.map((s) => (
                <LinkRow
                    key={s.id}
                    label={s.name}
                    detail={t("list.changes", { count: s.changes.length })}
                    onPress={() => router.push({ pathname: "/senaryo", params: { id: s.id } })}
                    below={s.result ? <Figures outlook={s.result} currency={currency} difference={s.difference} /> : <Text size="small" tone="ink2">{t("list.noForecast")}</Text>}
                >
                    {s.result && <Tag tone={VERDICT_TONES[s.result.verdict]}>{t(`verdict.${s.result.verdict}.tag`)}</Tag>}
                </LinkRow>
            ))}
        </Sheet>
    );
}

function Figures({ outlook, currency, difference = null }: { outlook: Outlook; currency: string; difference?: string | null }) {
    const t = useTranslations("scenarios.result");
    const { signed, date } = useFormat();
    const rows = [
        { label: t("end"), value: signed(outlook.end_balance, currency) },
        { label: `${t("lowest")} · ${date(outlook.lowest.date)}`, value: signed(outlook.lowest.balance, currency), danger: minorOf(outlook.lowest.balance) < 0 },
        ...(difference === null ? [] : [{ label: t("diff"), value: signed(difference, currency, true) }]),
    ];
    return rows.map((row) => (
        <View key={row.label} style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
            <Text size="small" tone="ink3" style={{ flexShrink: 1 }}>{row.label}</Text>
            <Text size="small" tone={"danger" in row && row.danger ? "danger" : "ink"} style={{ fontVariant: ["tabular-nums"] }}>{row.value}</Text>
        </View>
    ));
}
