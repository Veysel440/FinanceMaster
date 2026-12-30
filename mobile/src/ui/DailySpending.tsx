import { useQuery } from "@tanstack/react-query";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { monthGrid } from "@shared/utils/calendar.ts";
import { minorOf } from "@shared/utils/money.ts";
import { getData } from "@/api/client";
import type { DailyExpenses } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { heatLevel } from "@/utils/chart";
import { weekdayNames } from "@/utils/format";
import { Amount, Sheet, Text } from "./index";

/** Tonların saydamlığı: 0 harcama yok, 4 ayın en yüksek günü (web'deki /20, /45, /70 ve dolu). */
const SHADES = ["", "33", "73", "b3", ""] as const;

/** Bu ayın günlük harcama haritası; dokunulan günün tutarı üstte yazar. */
export function DailySpending({ today }: { today: string }) {
    const t = useTranslations("dashboard.daily");
    const tWeb = useTranslations("web.dashboard");
    const colors = useColors();
    const { locale, hidden } = usePreferences();
    const { day: dayName, month, money } = useFormat();
    const [picked, setPicked] = useState<string | null>(null);
    const thisMonth = today.slice(0, 7);
    const daily = useQuery({ queryKey: ["ledger", "daily", thisMonth], queryFn: ({ signal }) => getData<DailyExpenses>("/reports/daily", { month: thisMonth }, signal) });
    // Özetin yan bilgisidir: okunamazsa bölüm görünmez, sayfa çalışmaya devam eder.
    if (daily.data === undefined) return null;

    const { amounts, currency } = daily.data;
    const spent = (day: string) => minorOf(amounts[day] ?? "0");
    const max = Math.max(0, ...Object.keys(amounts).map(spent));
    // Ay değişince eski seçim kalmasın.
    const selected = picked?.startsWith(thisMonth) ? picked : today;
    const shade = (level: number) => (level === 0 ? colors.paper2 : `${colors.accent}${SHADES[level]}`);

    return (
        <Sheet title={t("title")} aside={<Text size="small" tone="ink3">{month(today)}</Text>}>
            <View style={{ padding: 16, gap: 12 }}>
                <View accessibilityLiveRegion="polite" style={{ flexDirection: "row", justifyContent: "space-between", gap: 12 }}>
                    <Text tone="ink2">{dayName(selected)}</Text>
                    {spent(selected) === 0 ? <Text tone="ink3">{tWeb("noSpend")}</Text> : <Amount value={amounts[selected]} currency={currency} kind="expense" font="strong" />}
                </View>
                <View style={{ gap: 5 }}>
                    <View accessible={false} importantForAccessibility="no-hide-descendants" style={{ flexDirection: "row", gap: 5 }}>
                        {weekdayNames(locale).map((name) => <Text key={name} size="small" tone="ink3" numberOfLines={1} style={{ flex: 1, textAlign: "center" }}>{name}</Text>)}
                    </View>
                    {monthGrid(thisMonth).map((week, i) => (
                        <View key={i} style={{ flexDirection: "row", gap: 5 }}>
                            {week.map((day, j) => {
                                if (day === null) return <View key={j} style={{ flex: 1 }} />;
                                // Gizlilikte ton da tutarı ele verir; yalnızca harcama olan gün belli olur.
                                const level = Math.min(heatLevel(spent(day), max), hidden ? 1 : 4);
                                return (
                                    <Pressable
                                        key={day}
                                        accessibilityRole="button"
                                        accessibilityState={{ selected: day === selected }}
                                        accessibilityLabel={`${dayName(day)}: ${spent(day) === 0 ? tWeb("noSpend") : money(amounts[day], currency)}`}
                                        onPress={() => setPicked(day)}
                                        style={{ flex: 1, height: 44, borderRadius: 3, alignItems: "center", justifyContent: "center", borderWidth: 2, borderColor: day === selected ? colors.ink : "transparent", backgroundColor: shade(level), opacity: day > today ? 0.4 : 1 }}
                                    >
                                        <Text size="small" font={day === today ? "strong" : "text"} style={{ color: level >= 3 ? colors.accentInk : level === 0 ? colors.ink3 : colors.ink }}>{Number(day.slice(8))}</Text>
                                    </Pressable>
                                );
                            })}
                        </View>
                    ))}
                </View>
                <View accessible={false} importantForAccessibility="no-hide-descendants" style={{ flexDirection: "row", alignItems: "center", gap: 6 }}>
                    <Text size="small" tone="ink3">{tWeb("less")}</Text>
                    {SHADES.map((_, level) => <View key={level} style={{ width: 12, height: 12, borderRadius: 2, backgroundColor: shade(level) }} />)}
                    <Text size="small" tone="ink3">{tWeb("more")}</Text>
                </View>
            </View>
        </Sheet>
    );
}
