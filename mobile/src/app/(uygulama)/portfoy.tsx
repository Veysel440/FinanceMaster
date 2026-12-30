import { keepPreviousData, useInfiniteQuery, useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { MarketSymbol, PageMeta, Portfolio, PortfolioTrade } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, LinkButton, LinkRow, Loaded, Meter, Notice, Select, Sheet, Text } from "@/ui";
import { Columns, Legend } from "@/ui/Columns";
import { Page } from "@/ui/Page";
import { SYMBOLS, unitOf } from "@/utils/assets";
import { isoDate } from "@/utils/format";

const ALL = "all";

/** Altın, gümüş ve döviz: değer, maliyet, kâr ve kayıtlar. Değeri ve kârı sunucu hesaplar. */
export default function PortfolioScreen() {
    const t = useTranslations("portfolio");
    const [symbol, setSymbol] = useState<MarketSymbol | typeof ALL>(ALL);
    const portfolio = useQuery({ queryKey: ["ledger", "portfolio"], queryFn: ({ signal }) => getData<Portfolio>("/portfolio", undefined, signal) });
    const trades = useInfiniteQuery({
        queryKey: ["ledger", "portfolio", "trades", symbol],
        queryFn: ({ pageParam, signal }) => request<{ data: PortfolioTrade[]; meta: PageMeta }>("GET", "/portfolio/trades", { query: { page: pageParam, symbol: symbol === ALL ? undefined : symbol }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
        placeholderData: keepPreviousData,
    });

    return (
        <Page back title={t("title")} onRefresh={() => Promise.all([portfolio.refetch(), trades.refetch()])}>
            <Button label={t("form.title")} onPress={() => router.push("/portfoy-kaydi")} />
            <Loaded query={trades}>
                {({ pages }) => {
                    const records = pages.flatMap((p) => p.data);
                    if (records.length === 0 && symbol === ALL) return <Sheet><Empty title={t("empty.title")} hint={t("empty.text")} /></Sheet>;
                    return (
                        <>
                            <Loaded query={portfolio}>{(data) => <Holdings portfolio={data} />}</Loaded>
                            <Sheet title={t("records.title")}>
                                {(symbol !== ALL || new Set(records.map((r) => r.symbol)).size > 1) && (
                                    <View style={{ padding: 16 }}>
                                        <SymbolFilter value={symbol} onChange={setSymbol} />
                                    </View>
                                )}
                                {records.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("records.none")}</Text>}
                                {records.map((trade) => <Trade key={trade.id} trade={trade} />)}
                                {trades.hasNextPage && <View style={{ paddingHorizontal: 16 }}><MoreButton busy={trades.isFetchingNextPage} onPress={() => void trades.fetchNextPage()} /></View>}
                            </Sheet>
                        </>
                    );
                }}
            </Loaded>
            <Sheet title={t("method.title")}>
                <View style={{ padding: 16, gap: 10 }}>
                    {(["average", "value", "networth", "advice"] as const).map((note) => <Text key={note} size="small" tone="ink2">{t(`method.${note}`)}</Text>)}
                </View>
            </Sheet>
        </Page>
    );
}

function SymbolFilter({ value, onChange }: { value: MarketSymbol | typeof ALL; onChange: (value: MarketSymbol | typeof ALL) => void }) {
    const t = useTranslations("portfolio.records");
    const tSymbol = useTranslations("rates.symbols");
    return <Select<MarketSymbol | typeof ALL> label={t("filter")} options={[{ value: ALL, label: t("all") }, ...SYMBOLS.map((s) => ({ value: s, label: tSymbol(s) }))]} value={value} onChange={onChange} />;
}

function MoreButton({ busy, onPress }: { busy: boolean; onPress: () => void }) {
    const t = useTranslations("mobile.nav");
    return <LinkButton label={t("older")} onPress={() => !busy && onPress()} />;
}

/** Miktar ve birimi: "12,5 gr", "3 adet", "1.250 USD". */
function useQuantity() {
    const t = useTranslations("portfolio.unit");
    const { quantity } = useFormat();
    return (value: string, symbol: MarketSymbol) => {
        const unit = unitOf(symbol);
        return `${quantity(value)} ${unit === "currency" ? symbol.toUpperCase() : t(unit)}`;
    };
}

const toneOf = (value: string) => (minorOf(value) < 0 ? "danger" : minorOf(value) > 0 ? "income" : "ink2");

function Holdings({ portfolio: p }: { portfolio: Portfolio }) {
    const t = useTranslations("portfolio");
    const tSymbol = useTranslations("rates.symbols");
    const signedPercent = useSignedPercent();
    const { money } = useFormat();
    const amount = (value: string) => money(value, p.currency);
    const stale = p.assets.filter((a) => a.stale);
    const realised = minorOf(p.realised_gain);

    return (
        <>
            <View style={{ gap: 4 }}>
                <Text size="small" tone="ink2" font="strong">{t("result.value")}</Text>
                <Text size="hero" font="serif" adjustsFontSizeToFit numberOfLines={1} style={{ fontVariant: ["lining-nums"] }}>{amount(p.value)}</Text>
                <Text size="small" tone="ink2">{t("result.note")}</Text>
            </View>
            {stale.length > 0 && <Notice tone="accent">{t("result.stale", { assets: stale.map((a) => tSymbol(a.symbol)).join(", ") })}</Notice>}
            <Sheet>
                <Line label={t("result.cost")}><Text font="strong">{amount(p.cost)}</Text></Line>
                <Line label={t(minorOf(p.gain) < 0 ? "result.loss" : "result.gain")} last={realised === 0}>
                    <Text font="strong" tone={toneOf(p.gain)}>{amount(p.gain)}{p.gain_percent !== null && <Text size="small" tone={toneOf(p.gain)}> {signedPercent(p.gain_percent)}</Text>}</Text>
                </Line>
                {realised !== 0 && <Line label={t(realised < 0 ? "result.realisedLoss" : "result.realised")} last><Text font="strong" tone={toneOf(p.realised_gain)}>{amount(p.realised_gain)}</Text></Line>}
            </Sheet>
            <Sheet title={t("held.title")}>
                {p.assets.length === 0 && <Text tone="ink2" style={{ padding: 16 }}>{t("held.none")}</Text>}
                {p.assets.map((asset) => <Asset key={asset.symbol} asset={asset} currency={p.currency} />)}
            </Sheet>
            {p.history.points.length > 1 && <History portfolio={p} />}
        </>
    );
}

/** Ay sonlarındaki ve bugünkü değer, maliyetiyle yan yana. */
function History({ portfolio: { history, currency } }: { portfolio: Portfolio }) {
    const t = useTranslations("portfolio.chart");
    const tCharts = useTranslations("common.charts");
    const colors = useColors();
    const { date, money, shortMonth } = useFormat();
    const { hidden } = usePreferences();
    const [picked, setPicked] = useState<string | null>(null);
    const current = history.points.find((p) => p.date === picked) ?? history.points[history.points.length - 1];
    const amounts = (p: typeof current) => `${t("value")} ${money(p.value, currency)} · ${t("cost")} ${money(p.cost, currency)}`;

    return (
        <Sheet title={t("title")}>
            {hidden ? (
                <Text tone="ink2" style={{ padding: 16 }}>{tCharts("hidden")}</Text>
            ) : (
                <>
                    <Line label={date(current.date)} hint={amounts(current)} last>{null}</Line>
                    <Columns
                        columns={history.points.map((p) => ({ key: p.date, label: shortMonth(p.date), spoken: `${date(p.date)}: ${amounts(p)}`, bars: [{ minor: minorOf(p.value), color: colors.accent }, { minor: minorOf(p.cost), color: colors.ink }] }))}
                        selected={current.date}
                        onSelect={setPicked}
                    />
                    <Legend items={[{ color: colors.accent, label: t("value") }, { color: colors.ink, label: t("cost") }]} />
                </>
            )}
            {!history.exact && <Text size="small" tone="ink3" style={{ paddingHorizontal: 16, paddingBottom: 12 }}>{t("approx")}</Text>}
        </Sheet>
    );
}

/** Kâr oranı: "+%12,3", zararda "−%3". */
function useSignedPercent() {
    const t = useTranslations("common.charts");
    const { percent } = useFormat();
    return (value: string) => `${minorOf(value) > 0 ? "+" : minorOf(value) < 0 ? "−" : ""}${t("sharePercent", { value: percent(value.replace("-", "")) })}`;
}

function Asset({ asset, currency }: { asset: Portfolio["assets"][number]; currency: string }) {
    const t = useTranslations("portfolio.held");
    const tSymbol = useTranslations("rates.symbols");
    const tCharts = useTranslations("common.charts");
    const quantity = useQuantity();
    const signedPercent = useSignedPercent();
    const colors = useColors();
    const { money, percent, price, shortDay } = useFormat();
    const { hidden } = usePreferences();
    const name = tSymbol(asset.symbol);
    const share = tCharts("sharePercent", { value: percent(asset.share_percent) });
    // Kayıtlı piyasa fiyatı yoksa gösterilen, kullanıcının kendi işlem fiyatıdır.
    const current = hidden && asset.price_source === "trade" ? money(0, currency) : price(asset.price);

    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 12, gap: 4, borderBottomWidth: 1, borderColor: colors.rule }}>
            <View style={{ flexDirection: "row", justifyContent: "space-between", alignItems: "baseline", gap: 12 }}>
                <Text style={{ flex: 1 }}>{name} <Text tone="ink2">{quantity(asset.quantity, asset.symbol)}</Text></Text>
                <Text font="strong">{money(asset.value, currency)}</Text>
            </View>
            <Text size="small" tone={toneOf(asset.gain)}>
                {money(asset.gain, currency)} {t(minorOf(asset.gain) < 0 ? "loss" : "gain")}{asset.gain_percent !== null && `, ${signedPercent(asset.gain_percent)}`}
            </Text>
            <Text size="small" tone="ink3">
                {[!hidden && t("average", { price: price(asset.average_cost) }), t("now", { price: current })].filter(Boolean).join(" · ")}
                {asset.price_on < isoDate(new Date()) && ` (${t("priceOf", { date: shortDay(asset.price_on) })})`}
            </Text>
            <Meter percent={Number(asset.share_percent)} label={name} text={t("share", { share })} color={colors.ink} />
            {!hidden && <Text size="small" tone="ink3">{t("share", { share })}</Text>}
        </View>
    );
}

function Trade({ trade }: { trade: PortfolioTrade }) {
    const t = useTranslations("portfolio.records");
    const tSymbol = useTranslations("rates.symbols");
    const quantity = useQuantity();
    const { date, money, price } = useFormat();
    const { hidden } = usePreferences();
    const details = [
        date(trade.traded_on),
        !hidden && `${quantity(trade.quantity, trade.symbol)} × ${price(trade.price)}`,
        minorOf(trade.fee) > 0 && t("fee", { amount: money(trade.fee, trade.currency) }),
        trade.transfer_id !== null && t("linked"),
        trade.note,
    ];
    return (
        <LinkRow
            label={t(trade.side, { asset: tSymbol(trade.symbol) })}
            detail={details.filter(Boolean).join(" · ")}
            below={trade.realised_gain !== null && <Text size="small" tone={toneOf(trade.realised_gain)}>{t(minorOf(trade.realised_gain) < 0 ? "loss" : "gain", { amount: money(trade.realised_gain, trade.currency) })}</Text>}
            onPress={() => router.push({ pathname: "/portfoy-kaydi", params: { id: trade.id } })}
        >
            <Text>{money(trade.net, trade.currency)}</Text>
        </LinkRow>
    );
}
