import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { StockDay } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, LinkButton, Loaded, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { splitDays } from "@/utils/stocks";

/** Borsa günleri (ADR 0098): kullanıcının yazdığı talep toplama, temettü ve bilanço günleri. */
export default function StockDays() {
    const t = useTranslations("stocks.days");
    const [showPast, setShowPast] = useState(false);
    const days = useQuery({ queryKey: ["ledger", "stock-days"], queryFn: ({ signal }) => getData<StockDay[]>("/stocks/days", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={days.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("add")} onPress={() => router.push("/borsa-gunu")} />
            <Loaded query={days}>
                {(all) => {
                    const { next, past } = splitDays(all, isoDate(new Date()));
                    return (
                        <>
                            <Sheet title={next.length > 0 ? t("next") : undefined}>{next.length > 0 ? next.map((d) => <Day key={d.id} day={d} />) : <Empty title={t("empty")} />}</Sheet>
                            {past.length > 0 && <LinkButton label={t("past", { count: past.length })} expanded={showPast} onPress={() => setShowPast(!showPast)} />}
                            {showPast && past.length > 0 && <Sheet>{past.map((d) => <Day key={d.id} day={d} />)}</Sheet>}
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function Day({ day }: { day: StockDay }) {
    const t = useTranslations("stocks.days");
    const tMobile = useTranslations("mobile");
    const tAccounts = useTranslations("accounts");
    const colors = useColors();
    const { date } = useFormat();
    const { busy, act } = useWrite();
    const remove = async () => {
        if (busy === null && (await confirm(t("confirm"), { yes: t("remove"), no: tAccounts("accountForm.cancel") }))) {
            await act({ name: "delete", send: () => request("DELETE", `/stocks/days/${day.id}`), done: t("removed"), failed: tMobile("error.failed") });
        }
    };
    return (
        <View style={{ flexDirection: "row", alignItems: "center", gap: 12, paddingHorizontal: 16, paddingVertical: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flex: 1, gap: 2 }}>
                <Text font="strong">{day.name}</Text>
                <Text size="small" tone="ink3">{t(`kinds.${day.kind}`)} · {date(day.on_date)}</Text>
            </View>
            <LinkButton tone="danger" label={t("remove")} spoken={`${t("remove")}: ${day.name}`} onPress={() => void remove()} />
        </View>
    );
}
