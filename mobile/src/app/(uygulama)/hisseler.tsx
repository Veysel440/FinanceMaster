import { useInfiniteQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { StockPage } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Empty, Field, LinkButton, LinkRow, Loaded, Sheet, Text } from "@/ui";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { useDebounced } from "@/utils/useDebounced";

/** BIST hisselerinde arama (ADR 0077). Yalnızca izleme: fiyat grafiği TradingView'in sayfasında açılır (ADR 0081). */
export default function Stocks() {
    const t = useTranslations("stocks");
    const tMobile = useTranslations("mobile");
    const { locale } = usePreferences();
    const { date } = useFormat();
    const { busy, act } = useWrite();
    const [search, setSearch] = useState("");
    const q = useDebounced(search.trim());
    const list = useInfiniteQuery({
        queryKey: ["ledger", "stocks", q],
        queryFn: ({ pageParam, signal }) => request<StockPage>("GET", "/stocks", { query: { q, page: pageParam }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    });
    const openChart = (code: string) => void Linking.openURL(`https://${locale === "tr" ? "tr" : "www"}.tradingview.com/symbols/BIST-${code}/`);
    const add = (code: string) => act({ name: `add-${code}`, send: () => request("POST", "/stocks", { body: { code } }), done: t("add.done", { code }), failed: tMobile("error.failed") });

    return (
        <Page back title={t("title")} onRefresh={list.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("terms.title")} onPress={() => router.push("/borsa-kavramlari")} />
            <Field label={t("search.label")} placeholder={t("search.placeholder")} value={search} onChangeText={setSearch} maxLength={60} autoCorrect={false} returnKeyType="search" clearButtonMode="while-editing" />
            <Loaded query={list}>
                {({ pages }) => {
                    const { addable, synced_at: synced } = pages[0].meta;
                    const stocks = pages.flatMap((p) => p.data);
                    return (
                        <>
                            {(stocks.length > 0 || q !== "") && (
                                <Sheet title={stocks.length === 0 ? undefined : t(q === "" ? "list.all" : "list.results")}>
                                    {stocks.length === 0 && <Empty title={t("none.title", { query: q })} hint={t("none.hint")} />}
                                    {stocks.map(({ code, name }) => <LinkRow key={code} label={code} detail={name ?? t("list.nameless")} onPress={() => openChart(code)}><Text size="small" tone="accent">{t("list.chart")}</Text></LinkRow>)}
                                    {list.hasNextPage && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tMobile("stocks.more")} onPress={() => void list.fetchNextPage()} /></View>}
                                </Sheet>
                            )}
                            {addable !== null && (
                                <View style={{ gap: 12 }}>
                                    <Text tone="ink2">{t("add.text", { code: addable })}</Text>
                                    <Button variant="quiet" label={t("add.submit", { code: addable })} busy={busy !== null} onPress={() => void add(addable)} />
                                </View>
                            )}
                            <Text size="small" tone="ink3">{synced === null ? t("pending") : t("synced", { date: date(isoDate(new Date(synced))) })} {t("chartNote")}</Text>
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}
