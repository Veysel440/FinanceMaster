import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { DividendLimit } from "@/api/types";
import { usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { LinkButton, Loaded, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { formatMoney } from "@/utils/format";

const LINKS = {
    kap: "https://www.kap.org.tr",
    law: "https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6362&MevzuatTur=1&MevzuatTertip=5",
    rules: "https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=18510&MevzuatTur=9&MevzuatTertip=5",
    gib: "https://cdn.gib.gov.tr/api/gibportal-file/file/getFile?objectKey=DUYURU%2FUNIVERSAL%2F2026%2F2026_Gecici67.pdf",
} as const;

/** Halka arz ve vergi rehberi (ADR 0098): sabit metin, kaynaklı. Tavsiye içermez. */
export default function StockGuide() {
    const t = useTranslations("stocks.guide");
    const colors = useColors();
    const { locale } = usePreferences();
    const limits = useQuery({ queryKey: ["ledger", "dividend-limits"], queryFn: ({ signal }) => getData<DividendLimit[]>("/stocks/dividend-limits", undefined, signal) });
    // Yasal tutar herkese aynıdır, gizlenmez.
    const legal = (amount: string) => formatMoney(amount, "TRY", locale);
    const source = (key: keyof typeof LINKS) => <LinkButton key={key} label={t(`links.${key}`)} onPress={() => void Linking.openURL(LINKS[key])} />;
    return (
        <Page back title={t("title")} onRefresh={limits.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Sheet title={t("ipo.title")}>
                <View style={{ padding: 16, gap: 14 }}>
                    <Items part="ipo" />
                    <LinkButton label={t("addDay")} onPress={() => router.push("/borsa-gunu")} />
                    {(["kap", "law", "rules"] as const).map(source)}
                </View>
            </Sheet>
            <Sheet title={t("tax.title")}>
                <View style={{ padding: 16, gap: 14 }}>
                    <Items part="tax" />
                    <View style={{ gap: 4 }}>
                        <Text font="strong">{t("limit.title")}</Text>
                        <Text tone="ink2">{t("limit.text")}</Text>
                    </View>
                    <Loaded query={limits}>
                        {(years) => years.map(({ year, limit, gross }) => (
                            <View key={year} style={{ borderLeftWidth: 2, borderColor: colors.ruleStrong, paddingLeft: 12 }}>
                                <Text size="small" tone="ink2">{t("limit.year", { year: String(year), limit: legal(limit), gross: legal(gross) })}</Text>
                            </View>
                        ))}
                    </Loaded>
                    {source("gib")}
                </View>
            </Sheet>
            <Text size="small" tone="ink3">{t("checked")}</Text>
        </Page>
    );
}

function Items({ part }: { part: "ipo" | "tax" }) {
    const t = useTranslations("stocks.guide");
    return (t.raw(`${part}.items`) as { name: string; text: string }[]).map(({ name, text }) => (
        <View key={name} style={{ gap: 4 }}>
            <Text font="strong">{name}</Text>
            <Text tone="ink2" style={{ lineHeight: 23 }}>{text}</Text>
        </View>
    ));
}
