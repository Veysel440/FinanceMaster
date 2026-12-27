import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import type { CategoryBreakdown } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Empty, Text } from "./index";

/** Kategorilere göre gider, büyükten küçüğe; `limit` sonrası "Diğer" satırında toplanır. */
export function CategoryBars({ breakdown, limit = Infinity }: { breakdown: CategoryBreakdown; limit?: number }) {
    const t = useTranslations("common.charts");
    const colors = useColors();
    const { money, share } = useFormat();
    const { hidden } = usePreferences();
    // İadesi giderini geçen kategori pay olarak gösterilemez (ADR 0071).
    const rows = breakdown.labels.map((name, i) => ({ name, minor: minorOf(breakdown.amounts[i]) })).filter((r) => r.minor > 0);
    const total = rows.reduce((sum, r) => sum + r.minor, 0);
    const rest = rows.slice(limit).reduce((sum, r) => sum + r.minor, 0);
    const shown = [...rows.slice(0, limit), ...(rest > 0 ? [{ name: t("other"), minor: rest }] : [])];
    const largest = Math.max(...shown.map((r) => r.minor), 1);

    if (shown.length === 0) return <Empty title={t("categoryEmptyTitle")} hint={t("categoryEmptyHint")} />;
    return shown.map((row, i) => (
        <View key={i} style={{ paddingHorizontal: 16, paddingVertical: 10, gap: 6, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                <Text numberOfLines={1} style={{ flexShrink: 1 }}>{row.name}</Text>
                <Text style={{ fontVariant: ["tabular-nums"] }}>
                    {money(fromMinor(row.minor), breakdown.currency)}
                    {!hidden && <Text size="small" tone="ink3">{"  "}{t("sharePercent", { value: share(row.minor, total) })}</Text>}
                </Text>
            </View>
            {!hidden && <View style={{ height: 6, width: `${(row.minor * 100) / largest}%`, minWidth: 2, borderRadius: 1, backgroundColor: colors.ink }} />}
        </View>
    ));
}
