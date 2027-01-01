import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData } from "@/api/client";
import type { StockStart } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { LinkButton, Loaded, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { percentOf } from "@/utils/stocks";

const SPK = "https://spk.gov.tr/yatirimcilar/izinsiz-sermaye-piyasasi-faaliyetleri";

/** "Borsaya başlamadan önce" (ADR 0097): kullanıcının kendi kayıtlarından üç bilgi. Puan ve tavsiye yoktur. */
export default function StockStartScreen() {
    const t = useTranslations("stocks.start");
    const start = useQuery({ queryKey: ["ledger", "stock-start"], queryFn: ({ signal }) => getData<StockStart>("/stocks/start", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={start.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Loaded query={start}>{(data) => <Blocks start={data} />}</Loaded>
            <Sheet title={t("know.title")}>
                <View style={{ padding: 16, gap: 10 }}>
                    {(["a", "b", "c", "d", "e"] as const).map((key) => <Text key={key} tone="ink2" style={{ lineHeight: 23 }}>• {t(`know.items.${key}`)}</Text>)}
                    <LinkButton label={t("spk")} onPress={() => void Linking.openURL(SPK)} />
                </View>
            </Sheet>
        </Page>
    );
}

function Blocks({ start: { fund, cards, cash, days } }: { start: StockStart }) {
    const t = useTranslations("stocks.start");
    const { locale, hidden } = usePreferences();
    const { money } = useFormat();
    const tl = (amount: string) => money(amount, "TRY");
    // Ay sayısı, gider bilinince fonu ele verir: gizliyken yazılmaz (ADR 0060).
    const covered = fund.covered !== null && hidden ? { months: "•••", days: "•••" } : fund.covered;
    const late = cards !== null && Number(cards.late) > 0;
    return (
        <>
            <Block part="fund" text={!fund.chosen ? t("fund.unset") : covered === null ? t("fund.missing") : t("fund.covered", { ...covered, target: fund.target_months })}>
                <LinkButton label={t("fund.link")} onPress={() => router.push("/acil-fon")} />
            </Block>
            <Block part="cards" text={cards === null ? t("cards.none") : late ? t("cards.late", { late: tl(cards.late), rate: percentOf(cards.rate, locale) }) : t("cards.clear", { debt: tl(cards.debt) })}>
                {cards !== null && <LinkButton label={t("cards.link")} onPress={() => router.push("/kartlar")} />}
                {late && <LinkButton label={t("cards.plan")} onPress={() => router.push("/borctan-cikis")} />}
            </Block>
            <Block part="cash" text={cash === null ? t("cash.none") : `${t("cash.text", { now: tl(cash.now), days, payments: tl(cash.payments), income: tl(cash.income) })} ${t("cash.limits")}`}>
                {cash !== null && <LinkButton label={t("cash.link")} onPress={() => router.push("/nakit-akisi")} />}
            </Block>
        </>
    );
}

function Block({ part, text, children }: { part: "fund" | "cards" | "cash"; text: string; children: React.ReactNode }) {
    const t = useTranslations("stocks.start");
    return (
        <Sheet title={t(`${part}.title`)}>
            <View style={{ padding: 16, gap: 8 }}>
                <Text style={{ lineHeight: 24 }}>{text}</Text>
                <Text size="small" tone="ink2">{t(`${part}.why`)}</Text>
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 20 }}>{children}</View>
            </View>
        </Sheet>
    );
}
