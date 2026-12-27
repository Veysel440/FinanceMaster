import { useMemo, useState } from "react";
import { View, type GestureResponderEvent } from "react-native";
import Svg, { Circle, Line as SvgLine, Path } from "react-native-svg";
import { useTranslations } from "use-intl";
import type { Forecast } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { balanceChart } from "@/utils/chart";
import { Legend } from "./Columns";
import { Text } from "./index";

const HEIGHT = 200;

/**
 * Gün gün bakiye tahmini: beklenen çizgi, olası aralık, planlanan kalemler ve en düşük gün.
 * Dokunulan günün tutarları grafiğin üstünde yazar; ekran okuyucu haftalık değerleri okur.
 */
export function BalanceChart({ forecast }: { forecast: Forecast }) {
    const t = useTranslations("cashflow");
    const tMobile = useTranslations("mobile.chart");
    const colors = useColors();
    const { money, shortDay, whole } = useFormat();
    const [width, setWidth] = useState(0);
    const [picked, setPicked] = useState<number | null>(null);
    const { points, currency, lowest } = forecast;
    const axis = useMemo(() => balanceChart(points, 0, HEIGHT).ticks.map((tick) => whole(tick, currency)), [points, whole, currency]);
    // Tutar etiketleri çizginin altında kalmasın: solda en uzun etiket kadar yer ayrılır.
    const left = Math.max(...axis.map((label) => label.length)) * 7.2 + 8;
    const plot = Math.max(width - left, 0);
    const chart = useMemo(() => balanceChart(points, plot, HEIGHT), [points, plot]);
    const index = useMemo(() => new Map(points.map((p, i) => [p.date, i])), [points]);

    const signed = (value: string) => `${value.startsWith("-") ? "−" : ""}${money(value, currency)}`;
    const pick = (e: GestureResponderEvent) => {
        const i = Math.round(((e.nativeEvent.locationX - left) * (points.length - 1)) / Math.max(plot, 1));
        setPicked(Math.min(Math.max(i, 0), points.length - 1));
    };
    // 30 günlük tahminde seçilen gün, 90 günlük tahmine geçince aralık dışında kalmasın.
    const day = picked === null ? undefined : points[picked];
    const lowestAt = index.get(lowest.date);
    const spoken = points.filter((_, i) => i % 7 === 0 || i === points.length - 1).map((p) => `${shortDay(p.date)}: ${signed(p.expected)}`).join("; ");

    return (
        <View>
            <View style={{ minHeight: 62, paddingHorizontal: 16, paddingTop: 12, gap: 2 }}>
                {day ? (
                    <>
                        <Text font="strong">{shortDay(day.date)}: {signed(day.expected)}</Text>
                        <Text size="small" tone="ink2">{t("chart.tooltip", { low: signed(day.low), high: signed(day.high) })}</Text>
                    </>
                ) : (
                    <>
                        <Text size="small" tone="ink2">{t("warning.low", { date: shortDay(lowest.date), amount: signed(lowest.balance) })}</Text>
                        <Text size="small" tone="ink3">{tMobile("pickDay")}</Text>
                    </>
                )}
            </View>
            <View
                accessible
                accessibilityRole="image"
                accessibilityLabel={`${t("chart.caption")}. ${spoken}`}
                onLayout={(e) => setWidth(e.nativeEvent.layout.width)}
                onStartShouldSetResponder={() => true}
                onResponderGrant={pick}
                onResponderMove={pick}
                style={{ height: HEIGHT, marginHorizontal: 16, marginTop: 8 }}
            >
                {width > 0 && (
                    <View style={{ pointerEvents: "none" }}>
                        <Svg width={plot} height={HEIGHT} style={{ marginLeft: left, overflow: "visible" }}>
                            {chart.ticks.map((tick) => (
                                <SvgLine key={tick} x1={0} x2={plot} y1={chart.y(tick)} y2={chart.y(tick)} stroke={tick === 0 && chart.ticks[0] < 0 ? colors.danger : colors.rule} strokeWidth={1} />
                            ))}
                            <Path d={chart.band} fill={colors.accent} fillOpacity={0.18} />
                            <Path d={chart.line} fill="none" stroke={colors.ink} strokeWidth={2} strokeLinejoin="round" />
                            {forecast.items.map((item, k) => {
                                const i = index.get(item.date);
                                return i !== undefined && <Circle key={k} cx={chart.x(i)} cy={chart.y(chart.rows[i].expected)} r={3.5} fill={item.type === "income" ? colors.income : colors.ink} stroke={colors.sheet} strokeWidth={1.5} />;
                            })}
                            {lowestAt !== undefined && <Circle cx={chart.x(lowestAt)} cy={chart.y(chart.rows[lowestAt].expected)} r={6} fill="none" stroke={colors.accent} strokeWidth={2} />}
                            {day && picked !== null && (
                                <>
                                    <SvgLine x1={chart.x(picked)} x2={chart.x(picked)} y1={0} y2={HEIGHT} stroke={colors.ink3} strokeWidth={1} />
                                    <Circle cx={chart.x(picked)} cy={chart.y(chart.rows[picked].expected)} r={5} fill={colors.accent} />
                                </>
                            )}
                        </Svg>
                        {chart.ticks.map((tick, i) => (
                            <Text key={tick} numberOfLines={1} tone={tick === 0 && chart.ticks[0] < 0 ? "danger" : "ink3"} style={{ position: "absolute", left: 0, width: left - 8, textAlign: "right", top: chart.y(tick) - 8, fontSize: 11, lineHeight: 16, fontVariant: ["tabular-nums"] }}>{axis[i]}</Text>
                        ))}
                    </View>
                )}
            </View>
            <View style={{ flexDirection: "row", justifyContent: "space-between", paddingLeft: 16 + left, paddingRight: 16, paddingTop: 10, paddingBottom: 6 }}>
                <Text size="small" tone="ink3">{t("chart.today")}</Text>
                <Text size="small" tone="ink3">{shortDay(points[points.length - 1].date)}</Text>
            </View>
            <Legend items={[{ color: colors.ink, label: t("chart.expected") }, { color: colors.accentWash, label: t("chart.band") }]} />
        </View>
    );
}
