import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import type { Trend } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Columns, Legend } from "./Columns";
import { Amount, Empty, Text } from "./index";

/** Ay ay gelir ve gider; dokunulan ayın tutarları üstte yazılır. */
export function TrendChart({ trend }: { trend: Pick<Trend, "labels" | "income_amounts" | "expense_amounts"> & { currency: string } }) {
    const t = useTranslations("common.charts");
    const colors = useColors();
    const { money, month: monthName, shortMonth } = useFormat();
    const { hidden } = usePreferences();
    const [picked, setPicked] = useState<string | null>(null);
    const rows = trend.labels.map((month, i) => ({ month, income: minorOf(trend.income_amounts[i]), expense: minorOf(trend.expense_amounts[i]), incomeText: trend.income_amounts[i], expenseText: trend.expense_amounts[i] }));
    const current = rows.find((r) => r.month === picked) ?? rows.at(-1);

    if (current === undefined) return <Empty title={t("trendEmptyTitle")} hint={t("trendEmptyHint")} />;
    if (hidden) return <Text tone="ink2" style={{ padding: 16 }}>{t("hidden")}</Text>;
    return (
        <>
            <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4 }}>
                <Text font="strong">{monthName(current.month)}</Text>
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 16 }}>
                    <Amount value={current.incomeText} currency={trend.currency} kind="income" />
                    <Amount value={current.expenseText} currency={trend.currency} kind="expense" />
                </View>
            </View>
            <Columns
                columns={rows.map((r) => ({
                    key: r.month,
                    label: shortMonth(r.month),
                    spoken: `${t("incomeTitle", { month: monthName(r.month), amount: money(r.incomeText, trend.currency) })}, ${t("expenseTitle", { month: monthName(r.month), amount: money(r.expenseText, trend.currency) })}`,
                    bars: [{ minor: r.income, color: colors.income }, { minor: r.expense, color: colors.ink }],
                }))}
                selected={current.month}
                onSelect={setPicked}
            />
            <Legend items={[{ color: colors.income, label: t("income") }, { color: colors.ink, label: t("expense") }]} />
        </>
    );
}
