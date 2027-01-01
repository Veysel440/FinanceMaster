import { useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { StockPage, StockWatch } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Field, LinkButton, LinkRow, Loaded, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { useDebounced } from "@/utils/useDebounced";

const PAGES = { "/borsa-baslangic": "start", "/borsa-hesapla": "calc", "/borsa-gunleri": "days", "/borsa-rehberi": "guide", "/borsa-kavramlari": "terms" } as const;

/** BIST hisselerinde arama ve takip listesi (ADR 0077, 0097). Yalnızca izleme: fiyat grafiği TradingView'in sayfasında açılır (ADR 0081). */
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
    const watches = useQuery({ queryKey: ["ledger", "stock-watches"], queryFn: ({ signal }) => getData<StockWatch[]>("/stocks/watches", undefined, signal) });
    const watched = new Set(watches.data?.map((w) => w.live_code));
    const openChart = (code: string) => void Linking.openURL(`https://${locale === "tr" ? "tr" : "www"}.tradingview.com/symbols/BIST-${code}/`);
    const add = (code: string) => act({ name: `add-${code}`, send: () => request("POST", "/stocks", { body: { code } }), done: t("add.done", { code }), failed: tMobile("error.failed") });

    const watch = (code: string) => act({ name: `watch-${code}`, send: () => request("PUT", "/stocks/watches", { body: { code } }), done: t("watch.added", { code }), failed: tMobile("error.failed") });

    return (
        <Page back title={t("title")} onRefresh={() => Promise.all([list.refetch(), watches.refetch()])}>
            <Text tone="ink2">{t("note")}</Text>
            <Sheet>{(Object.keys(PAGES) as (keyof typeof PAGES)[]).map((href) => <LinkRow key={href} label={t(`${PAGES[href]}.title`)} onPress={() => router.push(href)} />)}</Sheet>
            <Loaded query={watches}>
                {(items) => <Sheet title={t("watch.title")}>{items.length === 0 ? <Empty title={t("watch.empty")} /> : items.map((w) => <Watched key={w.id} item={w} onChart={openChart} />)}</Sheet>}
            </Loaded>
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
                                    {stocks.map(({ code, name }) => (
                                        <Row key={code} code={code} name={name}>
                                            <LinkButton label={t("list.chart")} spoken={`${t("list.chart")}: ${code}`} onPress={() => openChart(code)} />
                                            {watched.has(code) ? <Text size="small" tone="ink3">{t("watch.on")}</Text> : watches.isSuccess && <LinkButton tone="accent" label={t("watch.add")} spoken={`${t("watch.add")}: ${code}`} onPress={() => busy === null && void watch(code)} />}
                                        </Row>
                                    ))}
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

function Row({ code, name, note, children }: { code: string; name: string | null; note?: string | null; children: React.ReactNode }) {
    const t = useTranslations("stocks.list");
    const colors = useColors();
    return (
        <View style={{ paddingHorizontal: 16, paddingTop: 10, paddingBottom: 2, borderBottomWidth: 1, borderColor: colors.rule }}>
            <Text font="strong">{code}</Text>
            <Text size="small" tone="ink3">{name ?? t("nameless")}</Text>
            {note && <Text size="small">{note}</Text>}
            <View style={{ flexDirection: "row", flexWrap: "wrap", alignItems: "center", columnGap: 20 }}>{children}</View>
        </View>
    );
}

function Watched({ item: { id, code, live_code: live, name, note }, onChart }: { item: StockWatch; onChart: (code: string) => void }) {
    const t = useTranslations("stocks");
    const tAccounts = useTranslations("accounts");
    const tMobile = useTranslations("mobile");
    const { busy, act } = useWrite();
    const remove = async () => {
        if (busy === null && (await confirm(t("watch.confirm"), { yes: t("watch.remove"), no: tAccounts("accountForm.cancel") }))) {
            await act({ name: "unwatch", send: () => request("DELETE", `/stocks/watches/${id}`), done: t("watch.removed", { code }), failed: tMobile("error.failed") });
        }
    };
    const edit = t(note ? "watch.editNote" : "watch.addNote");
    return (
        <Row code={code} name={name} note={note}>
            {live === null && <Text size="small" tone="ink3">{t("watch.gone")}</Text>}
            {live !== null && <LinkButton label={t("list.chart")} spoken={`${t("list.chart")}: ${code}`} onPress={() => onChart(live)} />}
            {live !== null && <LinkButton label={edit} spoken={`${edit}: ${code}`} onPress={() => router.push({ pathname: "/takip-notu", params: { code: live } })} />}
            <LinkButton tone="danger" label={t("watch.remove")} spoken={`${t("watch.remove")}: ${code}`} onPress={() => void remove()} />
        </Row>
    );
}
