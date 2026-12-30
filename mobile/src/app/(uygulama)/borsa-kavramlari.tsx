import { View } from "react-native";
import { useTranslations } from "use-intl";
import { useColors } from "@/theme";
import { Text } from "@/ui";
import { Page } from "@/ui/Page";

type Term = { name: string; text: string; example: string };

/** Borsa kavramları (ADR 0081): sabit metin. Tavsiye ve sinyal içermez. */
export default function StockTerms() {
    const t = useTranslations("stocks.terms");
    const colors = useColors();
    return (
        <Page back title={t("title")}>
            <Text tone="ink2">{t("note")}</Text>
            {(t.raw("items") as Term[]).map(({ name, text, example }) => (
                <View key={name} style={{ gap: 6, paddingBottom: 16, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <Text size="title" font="serif" accessibilityRole="header">{name}</Text>
                    <Text tone="ink2">{text}</Text>
                    <View style={{ borderLeftWidth: 2, borderColor: colors.ruleStrong, paddingLeft: 12 }}><Text size="small" tone="ink2">{t("example")} {example}</Text></View>
                </View>
            ))}
        </Page>
    );
}
