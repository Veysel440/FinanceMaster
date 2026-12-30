import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import type { CategoryBreakdown } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Empty, Text } from "./index";

type Row = { name: string; minor: number; note?: string; /** Çubuğun altındaki satır; not gibi gizlenir. */ hint?: string };

/** Ad, tutar ve en büyüğe oranla çubuk. Çubuk, not (pay) ve ipucu gizlilik modunda yazılmaz: tutarı ele verirler. */
export function Bars({ rows, currency }: { rows: Row[]; currency: string }) {
    const colors = useColors();
    const { money } = useFormat();
    const { hidden } = usePreferences();
    const largest = Math.max(...rows.map((r) => r.minor), 1);
    return rows.map((row, i) => (
        <View key={i} style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 6, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                <Text numberOfLines={2} style={{ flexShrink: 1 }}>{row.name}</Text>
                <Text style={{ fontVariant: ["tabular-nums"] }}>
                    {row.minor < 0 ? "−" : ""}{money(fromMinor(row.minor), currency)}
                    {!hidden && row.note && <Text size="small" tone="ink3">{"  "}{row.note}</Text>}
                </Text>
            </View>
            {!hidden && row.minor > 0 && <View style={{ height: 6, width: `${(row.minor * 100) / largest}%`, minWidth: 2, borderRadius: 1, backgroundColor: colors.ink }} />}
            {!hidden && row.hint && <Text size="small" tone="ink3">{row.hint}</Text>}
        </View>
    ));
}

/** Kategorilere göre gider, büyükten küçüğe; `limit` sonrası "Diğer" satırında toplanır. */
export function CategoryBars({ breakdown, limit = Infinity }: { breakdown: CategoryBreakdown; limit?: number }) {
    const t = useTranslations("common.charts");
    const { share } = useFormat();
    // İadesi giderini geçen kategori pay olarak gösterilemez (ADR 0071).
    const rows = breakdown.labels.map((name, i) => ({ name, minor: minorOf(breakdown.amounts[i]) })).filter((r) => r.minor > 0);
    const total = rows.reduce((sum, r) => sum + r.minor, 0);
    const rest = rows.slice(limit).reduce((sum, r) => sum + r.minor, 0);
    const shown = [...rows.slice(0, limit), ...(rest > 0 ? [{ name: t("other"), minor: rest }] : [])];

    if (shown.length === 0) return <Empty title={t("categoryEmptyTitle")} hint={t("categoryEmptyHint")} />;
    return <Bars currency={breakdown.currency} rows={shown.map((r) => ({ ...r, note: t("sharePercent", { value: share(r.minor, total) }) }))} />;
}
