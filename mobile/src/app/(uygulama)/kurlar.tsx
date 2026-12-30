import { useQuery } from "@tanstack/react-query";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { MarketRate } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Empty, LinkButton, Loaded, Notice, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { rateGroups, rateSources } from "@/utils/assets";

/** Altın, gümüş ve döviz fiyatları. Piyasa bilgisidir: gizlilik modunda da yazılır. */
export default function Rates() {
    const t = useTranslations("rates");
    const { time } = useFormat();
    const rates = useQuery({
        queryKey: ["market-rates"],
        queryFn: ({ signal }) => getData<MarketRate[]>("/market-rates", undefined, signal),
        refetchInterval: 60_000,
    });
    return (
        <Page back title={t("title")} onRefresh={rates.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={rates}>
                {(list) => list.length === 0 ? <Sheet><Empty title={t("empty")} /></Sheet> : (
                    <>
                        {list.some((r) => r.stale) && <Notice>{t("stale")}</Notice>}
                        {rateGroups(list).map(({ group, items }) => (
                            <Sheet key={group} title={t(`groups.${group}`)}>
                                {items.map((rate, i) => <RateRow key={rate.symbol} rate={rate} last={i === items.length - 1} />)}
                            </Sheet>
                        ))}
                        <View>
                            {rateSources(list).map(({ source, at }) => (
                                <View key={source} style={{ flexDirection: "row", flexWrap: "wrap", alignItems: "center", columnGap: 6 }}>
                                    <Text size="small" tone="ink3">{t("updated")}: {time(at)}</Text>
                                    {/* TCMB kullanım koşulu: kuru gösterilirken adı ve adresi yazılır. */}
                                    {source === "tcmb" && <LinkButton label={t("tcmb")} onPress={() => void Linking.openURL("https://www.tcmb.gov.tr/")} />}
                                </View>
                            ))}
                        </View>
                    </>
                )}
            </Loaded>
            <Text size="small" tone="ink3">{t("disclaimer")}</Text>
        </Page>
    );
}

function RateRow({ rate, last }: { rate: MarketRate; last: boolean }) {
    const t = useTranslations("rates");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { price, percent } = useFormat();
    const minor = rate.change === null ? null : minorOf(rate.change);
    const direction = minor === null ? "unknown" : minor > 0 ? "up" : minor < 0 ? "down" : "flat";
    const value = rate.change === null ? "" : tCharts("sharePercent", { value: percent(rate.change.replace("-", "")) });
    const name = t(`symbols.${rate.symbol}`);
    const figures = { fontVariant: ["tabular-nums" as const, "lining-nums" as const] };
    return (
        <View
            accessible
            accessibilityLabel={`${name}. ${t("columns.buy")} ${price(rate.buy)}, ${t("columns.sell")} ${price(rate.sell)}, ${t(`change.${direction}`, { value })}`}
            style={{ flexDirection: "row", alignItems: "center", gap: 12, paddingHorizontal: 16, paddingVertical: 10, borderBottomWidth: last ? 0 : 1, borderColor: colors.rule }}
        >
            <View style={{ flex: 1, gap: 2 }}>
                <Text>{name}</Text>
                <Text size="small" tone={direction === "up" ? "income" : direction === "down" ? "danger" : "ink3"} style={figures}>{{ up: `▲ ${value}`, down: `▼ ${value}`, flat: `= ${value}`, unknown: "—" }[direction]}</Text>
            </View>
            <View style={{ alignItems: "flex-end", gap: 2 }}>
                <Text font="strong" style={figures}>{price(rate.sell)}</Text>
                <Text size="small" tone="ink3" style={figures}>{t("columns.buy")} {price(rate.buy)}</Text>
            </View>
        </View>
    );
}
