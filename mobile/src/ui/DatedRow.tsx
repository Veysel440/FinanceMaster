import { View } from "react-native";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Text } from "./index";

/** Günü, notları ve tutarı olan planlı hareket. */
export function DatedRow({ date, title, notes, amount, currency, type }: { date: string; title: string; notes: string[]; amount: string; currency: string; type: "income" | "expense" }) {
    const colors = useColors();
    const { shortDay } = useFormat();
    return (
        <View style={{ minHeight: 52, paddingHorizontal: 16, paddingVertical: 8, flexDirection: "row", alignItems: "center", gap: 12, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flex: 1, gap: 2 }}>
                <Text numberOfLines={2}>{title}</Text>
                <Text size="small" tone="ink3">{[shortDay(date), ...notes].join(" · ")}</Text>
            </View>
            <Amount value={amount} currency={currency} kind={type} />
        </View>
    );
}
