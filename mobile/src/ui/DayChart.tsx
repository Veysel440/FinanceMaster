import { useMemo, useState } from "react";
import { View, type GestureResponderEvent } from "react-native";
import Svg, { Line as SvgLine } from "react-native-svg";
import { useTranslations } from "use-intl";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { dayChart } from "@/utils/chart";
import { Text } from "./index";

const HEIGHT = 200;

type Props = {
    /** Eksenin kapsadığı çizgiler (kuruş); her biri aynı günlerden oluşur. */
    series: number[][];
    currency: string;
    /** Ekran okuyucunun söylediği. */
    label: string;
    endLabel: string;
    /** Grafiğin üstündeki yazı: dokunulan günün sırası ya da null. */
    header: (picked: number | null) => React.ReactNode;
    children: (chart: ReturnType<typeof dayChart>, picked: number | null) => React.ReactNode;
};

/** Gün gün bakiye çizgilerinin zemini: eksen, tutar etiketleri ve dokunulan gün. */
export function DayChart({ series, currency, label, endLabel, header, children }: Props) {
    const t = useTranslations("cashflow.chart");
    const colors = useColors();
    const { whole } = useFormat();
    const [width, setWidth] = useState(0);
    const [touched, setTouched] = useState<number | null>(null);
    const last = series[0].length - 1;
    // Dönem kısalınca eski seçim aralık dışında kalmasın.
    const picked = touched !== null && touched <= last ? touched : null;
    const axis = useMemo(() => dayChart(series, 0, HEIGHT).ticks.map((tick) => whole(tick, currency)), [series, whole, currency]);
    // Tutar etiketleri çizginin altında kalmasın: solda en uzun etiket kadar yer ayrılır.
    const left = Math.max(...axis.map((text) => text.length)) * 7.2 + 8;
    const plot = Math.max(width - left, 0);
    const chart = useMemo(() => dayChart(series, plot, HEIGHT), [series, plot]);
    const isZero = (tick: number) => tick === 0 && chart.ticks[0] < 0;
    const pick = (e: GestureResponderEvent) => setTouched(Math.min(Math.max(Math.round(((e.nativeEvent.locationX - left) * last) / Math.max(plot, 1)), 0), last));

    return (
        <View>
            <View style={{ minHeight: 62, paddingHorizontal: 16, paddingTop: 12, gap: 2 }}>{header(picked)}</View>
            <View
                accessible
                accessibilityRole="image"
                accessibilityLabel={label}
                onLayout={(e) => setWidth(e.nativeEvent.layout.width)}
                onStartShouldSetResponder={() => true}
                onResponderGrant={pick}
                onResponderMove={pick}
                style={{ height: HEIGHT, marginHorizontal: 16, marginTop: 8 }}
            >
                {width > 0 && (
                    <View style={{ pointerEvents: "none" }}>
                        <Svg width={plot} height={HEIGHT} style={{ marginLeft: left, overflow: "visible" }}>
                            {chart.ticks.map((tick) => <SvgLine key={tick} x1={0} x2={plot} y1={chart.y(tick)} y2={chart.y(tick)} stroke={isZero(tick) ? colors.danger : colors.rule} strokeWidth={1} />)}
                            {picked !== null && <SvgLine x1={chart.x(picked)} x2={chart.x(picked)} y1={0} y2={HEIGHT} stroke={colors.ink3} strokeWidth={1} />}
                            {children(chart, picked)}
                        </Svg>
                        {chart.ticks.map((tick, i) => (
                            <Text key={tick} numberOfLines={1} tone={isZero(tick) ? "danger" : "ink3"} style={{ position: "absolute", left: 0, width: left - 8, textAlign: "right", top: chart.y(tick) - 8, fontSize: 11, lineHeight: 16, fontVariant: ["tabular-nums"] }}>{axis[i]}</Text>
                        ))}
                    </View>
                )}
            </View>
            <View style={{ flexDirection: "row", justifyContent: "space-between", paddingLeft: 16 + left, paddingRight: 16, paddingTop: 10, paddingBottom: 6 }}>
                <Text size="small" tone="ink3">{t("today")}</Text>
                <Text size="small" tone="ink3">{endLabel}</Text>
            </View>
        </View>
    );
}
