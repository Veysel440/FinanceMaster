import { router } from "expo-router";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf, sumMinor } from "@shared/utils/money.ts";
import type { Transaction } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Text } from "./index";

/** Defter satırı; bölünen, taksit, kredi faizi ya da iade olan kayıt ayrıntısında yazar. */
export function EntryRow({ entry, showDate = false }: { entry: Transaction; showDate?: boolean }) {
    const t = useTranslations("transactions.ledger");
    const colors = useColors();
    const tWeb = useTranslations("web.transactions");
    const tSplit = useTranslations("split");
    const { date, money } = useFormat();
    const refunded = minorOf(entry.refunded_amount);
    const state = entry.is_reversal
        ? t("reversal")
        : refunded === 0
          ? null
          : refunded < minorOf(entry.amount)
            ? tWeb("partlyReversed", { amount: money(entry.refunded_amount, entry.currency) })
            : tWeb("reversed");
    const category = entry.splits.length > 0 ? tSplit("badge") : entry.description && entry.category;
    // Ana kategorinin payı ve ayrılanlar; ters kayıtta da artı yazılır.
    const rest = minorOf(entry.amount) - sumMinor(entry.splits.map((s) => s.amount));
    const shares = entry.splits.length === 0 ? [] : [{ category: entry.category, minor: rest }, ...entry.splits.map((s) => ({ category: s.category, minor: minorOf(s.amount) }))];
    const plan = entry.installment_plan_id !== null ? tWeb("installment") : entry.loan_id !== null ? tWeb("loan") : entry.term_deposit_id !== null ? tWeb("deposit") : entry.zakat_payment_id !== null ? tWeb("zakat") : null;
    const detail = [showDate && date(entry.date), category, entry.account, plan, state].filter(Boolean).join(" · ");
    return (
        <Pressable
            accessibilityRole="button"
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
                {shares.length > 0 && <Text size="small" tone="ink2">{shares.map((s) => `${s.category ?? ""} ${money(fromMinor(Math.abs(s.minor)), entry.currency)}`).join(" · ")}</Text>}
                <Text size="small" tone="ink3" numberOfLines={2}>{detail}</Text>
            </View>
            <Amount value={entry.amount} currency={entry.currency} kind={entry.type === "income" ? "income" : "expense"} font="strong" />
        </Pressable>
    );
}
