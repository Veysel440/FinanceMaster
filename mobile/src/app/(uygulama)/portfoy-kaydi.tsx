import { useLocalSearchParams } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { normalizeAmountInput } from "@shared/utils/amountInput.ts";
import { minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { Account, MarketRate, MarketSymbol, PortfolioTrade } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Field, Loaded, Notice, Segments, Select, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { DateField } from "@/ui/DateField";
import { FormScreen } from "@/ui/FormScreen";
import { useFormData } from "@/ui/useFormData";
import { useWrite } from "@/ui/useWrite";
import { decimalInput, SYMBOLS, unitOf } from "@/utils/assets";
import { amountText, isoDate, percentText } from "@/utils/format";

type FormData = { trade: PortfolioTrade | null; accounts: Account[]; rates: MarketRate[] };

/** Altın ya da döviz alış/satış kaydı; `id` verilirse var olanın düzeltilmesi. Gerçek bir alım satım yapmaz. */
export default function TradeScreen() {
    const { id } = useLocalSearchParams<{ id?: string }>();
    const t = useTranslations("portfolio");
    const form = useFormData<FormData>(["trade", id ?? "new"], async (signal) => {
        const [trade, accounts, rates] = await Promise.all([
            id ? getData<PortfolioTrade>(`/portfolio/trades/${encodeURIComponent(id)}`, undefined, signal) : null,
            getData<Account[]>("/accounts", undefined, signal),
            getData<MarketRate[]>("/market-rates", undefined, signal),
        ]);
        return { trade, accounts, rates };
    });
    return (
        <FormScreen title={t(id ? "edit.title" : "form.title")}>
            <Loaded query={form}>{(data) => <TradeForm key={data.trade?.id ?? "new"} {...data} />}</Loaded>
        </FormScreen>
    );
}

function TradeForm({ trade, accounts, rates }: FormData) {
    const t = useTranslations("portfolio");
    const tSymbol = useTranslations("rates.symbols");
    const tMobile = useTranslations("mobile.error");
    const tNav = useTranslations("common.nav");
    const { locale } = usePreferences();
    const { price: unitPrice } = useFormat();
    const { busy, error, save } = useWrite();
    const today = isoDate(new Date());
    const number = (value: string | undefined) => (value === undefined ? "" : percentText(value, locale));
    const [side, setSide] = useState<PortfolioTrade["side"]>(trade?.side ?? "buy");
    const [symbol, setSymbol] = useState<MarketSymbol>(trade?.symbol ?? "gold");
    const [quantity, setQuantity] = useState(number(trade?.quantity));
    const [price, setPrice] = useState(number(trade?.price));
    const [fee, setFee] = useState(trade && minorOf(trade.fee) > 0 ? amountText(trade.fee, locale) : "");
    const [day, setDay] = useState(trade?.traded_on ?? today);
    const [accountId, setAccountId] = useState(trade?.account_id ?? 0);
    const [note, setNote] = useState(trade?.note ?? "");

    const rate = rates.find((r) => r.symbol === symbol);
    // Alırken satış, satarken alış fiyatı geçerlidir; bayat fiyat önerilmez.
    const suggested = rate && !rate.stale && day === today ? unitPrice(side === "buy" ? rate.sell : rate.buy) : undefined;
    const usable = accounts.filter((a) => a.type !== "credit_card" && a.currency === "TRY");
    const options = [{ value: 0, label: t("form.noAccount") }, ...usable.map((a) => ({ value: a.id, label: a.name }))];
    // Kaydın hesabı arşivlenmiş olabilir: seçim sessizce değişmez.
    if (trade?.account_id && !options.some((o) => o.value === trade.account_id)) options.push({ value: trade.account_id, label: `(${t("form.archived")})` });
    const foreign = [...new Set(accounts.map((a) => a.currency))].filter((c) => c !== "TRY");

    // Eksik ya da hatalı alanı sunucu alanın adıyla söyler.
    const submit = () => {
        const body = {
            side,
            symbol,
            quantity: decimalInput(quantity, locale),
            price: price.trim() === "" ? null : decimalInput(price, locale),
            fee: normalizeAmountInput(fee) || null,
            traded_on: day,
            account_id: accountId || null,
            note: note.trim() || null,
        };
        void save({
            name: "save",
            send: (idempotencyKey) => (trade ? request("PUT", `/portfolio/trades/${trade.id}`, { body }) : request("POST", "/portfolio/trades", { body, idempotencyKey })),
            done: t(trade ? "toast.updated" : `toast.${side}`),
            failed: tMobile("failed"),
        });
    };

    const remove = async () => {
        if (trade === null || !(await confirm(t("edit.confirmDelete"), { yes: t("edit.delete"), no: tNav("close") }))) return;
        await save({ name: "delete", send: () => request("DELETE", `/portfolio/trades/${trade.id}`), done: t("toast.deleted"), failed: tMobile("failed") });
    };

    return (
        <>
            {trade && <Text tone="ink2">{t("edit.note")}</Text>}
            <Segments label={t("form.side")} value={side} onChange={setSide} options={[{ value: "buy", label: t("form.buy") }, { value: "sell", label: t("form.sell") }]} />
            <Select label={t("form.symbol")} options={SYMBOLS.map((s) => ({ value: s, label: tSymbol(s) }))} value={symbol} onChange={setSymbol} />
            <View style={{ gap: 6 }}>
                <Field label={t("form.quantity")} value={quantity} onChangeText={setQuantity} keyboardType={unitOf(symbol) === "piece" ? "number-pad" : "decimal-pad"} maxLength={20} />
                <Text size="small" tone="ink3">{t("form.quantityHint")}</Text>
            </View>
            <DateField label={t("form.date")} value={day} onChange={setDay} max={today} />
            <View style={{ gap: 6 }}>
                <Field label={t("form.price")} value={price} onChangeText={setPrice} placeholder={suggested} keyboardType="decimal-pad" maxLength={20} />
                <Text size="small" tone="ink3">{t("form.priceHint")}</Text>
                <Quote rate={rate} />
            </View>
            <View style={{ gap: 6 }}>
                <Field label={`${t("form.fee")} ${t("form.optional")}`} value={fee} onChangeText={setFee} keyboardType="decimal-pad" maxLength={20} />
                <Text size="small" tone="ink3">{t("form.feeHint")}</Text>
            </View>
            <View style={{ gap: 6 }}>
                <Select label={`${t("form.account")} ${t("form.optional")}`} options={options} value={accountId} onChange={setAccountId} />
                <Text size="small" tone="ink3">{t("form.accountHint")}</Text>
            </View>
            <Field label={`${t("form.note")} ${t("form.optional")}`} value={note} onChangeText={setNote} maxLength={120} />
            {trade === null && foreign.length > 0 && <Text size="small" tone="ink2">{t("foreign", { currencies: foreign.join(", ") })}</Text>}
            {error !== null && <Notice>{error}</Notice>}
            <Button label={t(trade ? "form.save" : "form.submit")} busy={busy === "save"} disabled={busy !== null} onPress={submit} />
            {trade && (
                <View style={{ gap: 6 }}>
                    <Button variant="danger" label={t("edit.delete")} busy={busy === "delete"} disabled={busy !== null} onPress={() => void remove()} />
                    <Text size="small" tone="ink3">{t("edit.deleteHint")}</Text>
                </View>
            )}
        </>
    );
}

/** Seçilen varlığın son fiyatı, kaynağı ve saati. */
function Quote({ rate }: { rate?: MarketRate }) {
    const t = useTranslations("portfolio.quote");
    const tRates = useTranslations("rates");
    const { price, time } = useFormat();
    const text = rate
        ? t(rate.stale ? "stale" : "current", {
              buy: price(rate.buy),
              sell: price(rate.sell),
              source: rate.source === "tcmb" ? tRates("tcmb") : "Trunçgil Finans",
              market: time(rate.quoted_at),
              fetched: time(rate.fetched_at),
          })
        : t("none");
    return <Text size="small" tone="ink2" accessibilityLiveRegion="polite">{text}</Text>;
}
