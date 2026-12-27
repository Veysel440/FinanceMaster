import { useMemo } from "react";
import { View } from "react-native";
import { Circle, Path } from "react-native-svg";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import type { Forecast } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Legend } from "./Columns";
import { DayChart } from "./DayChart";
import { Text } from "./index";

/**
 * Gün gün bakiye tahmini: beklenen çizgi, olası aralık, planlanan kalemler ve en düşük gün.
 * Dokunulan günün tutarları grafiğin üstünde yazar; ekran okuyucu haftalık değerleri okur.
 */
export function BalanceChart({ forecast }: { forecast: Forecast }) {
    const t = useTranslations("cashflow");
    const tMobile = useTranslations("mobile.chart");
    const colors = useColors();
    const { money, shortDay } = useFormat();
    const { points, currency, lowest } = forecast;
    const series = useMemo(() => (["expected", "low", "high"] as const).map((key) => points.map((p) => minorOf(p[key]))), [points]);
    const index = useMemo(() => new Map(points.map((p, i) => [p.date, i])), [points]);
    const [expected, low, high] = series;
    const lowestAt = index.get(lowest.date);

    const signed = (value: string) => `${value.startsWith("-") ? "−" : ""}${money(value, currency)}`;
    const spoken = points.filter((_, i) => i % 7 === 0 || i === points.length - 1).map((p) => `${shortDay(p.date)}: ${signed(p.expected)}`).join("; ");

    return (
        <View>
            <DayChart
                series={series}
                currency={currency}
                label={`${t("chart.caption")}. ${spoken}`}
                endLabel={shortDay(points[points.length - 1].date)}
                header={(picked) =>
                    picked === null ? (
                        <>
                            <Text size="small" tone="ink2">{t("warning.low", { date: shortDay(lowest.date), amount: signed(lowest.balance) })}</Text>
                            <Text size="small" tone="ink3">{tMobile("pickDay")}</Text>
                        </>
                    ) : (
                        <>
                            <Text font="strong">{shortDay(points[picked].date)}: {signed(points[picked].expected)}</Text>
                            <Text size="small" tone="ink2">{t("chart.tooltip", { low: signed(points[picked].low), high: signed(points[picked].high) })}</Text>
                        </>
                    )
                }
            >
                {(chart, picked) => (
                    <>
                        <Path d={chart.area(low, high)} fill={colors.accent} fillOpacity={0.18} />
                        <Path d={chart.line(expected)} fill="none" stroke={colors.ink} strokeWidth={2} strokeLinejoin="round" />
                        {forecast.items.map((item, k) => {
                            const i = index.get(item.date);
                            return i !== undefined && <Circle key={k} cx={chart.x(i)} cy={chart.y(expected[i])} r={3.5} fill={item.type === "income" ? colors.income : colors.ink} stroke={colors.sheet} strokeWidth={1.5} />;
                        })}
                        {lowestAt !== undefined && <Circle cx={chart.x(lowestAt)} cy={chart.y(expected[lowestAt])} r={6} fill="none" stroke={colors.accent} strokeWidth={2} />}
                        {picked !== null && <Circle cx={chart.x(picked)} cy={chart.y(expected[picked])} r={5} fill={colors.accent} />}
                    </>
                )}
            </DayChart>
            <Legend items={[{ color: colors.ink, label: t("chart.expected") }, { color: colors.accentWash, label: t("chart.band") }]} />
        </View>
    );
}
