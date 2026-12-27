import { router } from "expo-router";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import type { Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Text } from "./index";

/** Defter satırı. Ters kayıt (iptal/iade) düzenlenemez, bu yüzden açılmaz (ADR 0071). */
export function EntryRow({ entry, showDate = false }: { entry: Transaction; showDate?: boolean }) {
    const t = useTranslations("transactions.ledger");
    const colors = useColors();
    const { date } = useFormat();
    const detail = [showDate && date(entry.date), entry.description && entry.category, entry.account, entry.is_reversal && t("reversal")].filter(Boolean).join(" · ");
    return (
        <Pressable
            accessibilityRole={entry.is_reversal ? undefined : "button"}
            disabled={entry.is_reversal}
            onPress={() => router.push({ pathname: "/kayit", params: { id: entry.id } })}
            style={({ pressed }) => ({
                minHeight: 60,
                paddingHorizontal: 16,
                paddingVertical: 10,
                flexDirection: "row",
                alignItems: "center",
                justifyContent: "space-between",
                gap: 12,
                borderBottomWidth: 1,
                borderColor: colors.rule,
                backgroundColor: pressed ? colors.paper2 : "transparent",
            })}
        >
            <View style={{ flex: 1, gap: 2 }}>
                <Text numberOfLines={1}>{entry.description || entry.category}</Text>
                <Text size="small" tone="ink3" numberOfLines={1}>{detail}</Text>
            </View>
            <Amount value={entry.amount} currency={entry.currency} kind={entry.type === "income" ? "income" : "expense"} font="strong" />
        </Pressable>
    );
}
