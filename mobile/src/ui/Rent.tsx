import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import type { Rent } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Text } from "./index";

/** "%31,13"; düşüşte "−%1,20". */
function useRate() {
    const t = useTranslations("common.charts");
    const { percent } = useFormat();
    return (rate: string) => `${rate.startsWith("-") ? "−" : ""}${t("sharePercent", { value: percent(rate.replace("-", "")) })}`;
}

/** Yenilemenin yasal tavanı ve oranın nereden geldiği (ADR 0085). */
export function RentCap({ renewal }: { renewal: NonNullable<Rent["renewal"]> }) {
    const t = useTranslations("rent");
    const { date, money, month } = useFormat();
    const rate = useRate();
    const { cap, rate: percent, max_increase: increase } = renewal;
    return (
        <View style={{ gap: 4 }}>
            <Text tone="ink2">{t("capOn", { date: date(renewal.date) })}</Text>
            {cap !== null && percent !== null && increase !== null && (
                <>
                    <Text size="heading" font="serif">{money(cap, "TRY")}</Text>
                    <Text tone="ink2">{t(renewal.past ? "capTextRenewed" : "capText", { current: money(renewal.current, "TRY"), rate: rate(percent), increase: money(increase, "TRY") })}</Text>
                </>
            )}
            <Text size="small" tone="ink3">{t(renewal.rate_kind, { month: month(renewal.rate_month), needed: month(renewal.needed_month) })}</Text>
        </View>
    );
}

/** İstenen kira tavanı aşıyor mu, düzenli ödeme bu tutara geçebilir mi (ADR 0088). */
export function RentAsked({ asked, estimate }: { asked: NonNullable<Rent["asked"]>; estimate: boolean }) {
    const t = useTranslations("rent");
    const { hidden } = usePreferences();
    const { date, money } = useFormat();
    const rate = useRate();
    const over = asked.over !== null && minorOf(asked.over) > 0;
    return (
        <View style={{ gap: 6 }}>
            <Text>{t("new", { amount: money(asked.amount, "TRY"), rate: rate(asked.change), yearly: money(asked.yearly, "TRY") })}</Text>
            {asked.over !== null && <Text font="strong" tone={over ? "danger" : "ink"}>{over ? t(estimate ? "overEstimate" : "over", { amount: money(asked.over, "TRY") }) : t(estimate ? "withinEstimate" : "within")}</Text>}
            {asked.state === "in_use" && <Text tone="ink2">{t("apply.inUse")}</Text>}
            {asked.state === "waiting" && asked.wait_for !== null && <Text tone="ink2">{t("apply.wait", { date: date(asked.wait_for) })}</Text>}
            {asked.state === "ready" && asked.from !== null && <Text tone="ink2">{hidden ? t("apply.masked") : t("apply.hint", { date: date(asked.from) })}</Text>}
        </View>
    );
}
