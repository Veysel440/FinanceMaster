import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { TermDeposit, TermDepositPage } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, Empty, Line, LinkButton, Loaded, Notice, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { depositTotals, SOON } from "@/utils/deposit";
import { formatMoney } from "@/utils/format";

const LAW = "https://www.resmigazete.gov.tr/eskiler/2025/07/20250709-6.pdf";

/** Vadeli hesaplar (ADR 0095, 0096): vadesi en yakın olan üstte. */
export default function DepositsScreen() {
    const t = useTranslations("deposit");
    const { money } = useFormat();
    const { locale } = usePreferences();
    const [showClosed, setShowClosed] = useState(false);
    const page = useQuery({ queryKey: ["ledger", "term-deposits"], queryFn: ({ signal }) => request<TermDepositPage>("GET", "/term-deposits", { signal }) });
    return (
        <Page back title={t("title")} onRefresh={page.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("form.titleNew")} onPress={() => router.push("/vadeli-hesap")} />
            <Loaded query={page}>
                {({ data, meta: { guarantee } }) => {
                    const open = data.filter((d) => d.closed_on === null);
                    const closed = data.filter((d) => d.closed_on !== null);
                    return (
                        <>
                            {open.length === 0 && <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet>}
                            {depositTotals(open).map((total) => (
                                <Sheet key={total.currency}>
                                    <Line label={t("totalPrincipal")}><Text font="strong">{money(total.principal, total.currency)}</Text></Line>
                                    <Line label={t("totalNet")} last><Text font="strong">{money(total.net, total.currency)}</Text></Line>
                                </Sheet>
                            ))}
                            {guarantee.exceeded.map((o) => (
                                <Notice key={o.bank} tone="accent">{t("over", { bank: o.bank, total: money(o.total, "TRY"), year: String(guarantee.year), over: money(o.over, "TRY") })}</Notice>
                            ))}
                            {open.map((d) => <Deposit key={d.id} item={d} />)}
                            {closed.length > 0 && <LinkButton label={t("closedTitle", { count: closed.length })} expanded={showClosed} onPress={() => setShowClosed(!showClosed)} />}
                            {showClosed && closed.map((d) => <Closed key={d.id} item={d} />)}
                            {/* Sınır herkese açık bilgidir, tutarlar gizliyken de yazılır. */}
                            <Method
                                title={t("rules.title")}
                                paragraphs={[t("rules.interest"), t("rules.tax"), t("rules.guarantee", { year: String(guarantee.year), limit: formatMoney(guarantee.limit, "TRY", locale) }), t("rules.worth"), t("rules.advice")]}
                            >
                                <LinkButton label={t("rules.law")} onPress={() => void Linking.openURL(LAW)} />
                            </Method>
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function Deposit({ item }: { item: TermDeposit }) {
    const t = useTranslations("deposit");
    const tChart = useTranslations("common.charts");
    const { date, money, percent } = useFormat();
    const amount = (value: string) => money(value, item.currency);
    const rate = (value: string) => tChart("sharePercent", { value: percent(value) });
    const mature = item.left <= 0;
    const close = t(mature ? "close" : "closeEarly");
    return (
        <Sheet title={item.bank}>
            <View style={{ padding: 16, gap: 14 }}>
                <Text size="small" tone="ink2">{t("summary", { rate: rate(item.rate), days: String(item.days) })}</Text>
                <View>
                    <Text size="small" tone="ink3">{t("matures")}</Text>
                    <Text font="strong" tone={item.left <= SOON ? "accent" : "ink"}>{item.left < 0 ? t("mature") : t("left", { count: item.left })}</Text>
                    <Text size="small" tone="ink3">{date(item.matures_on)}</Text>
                </View>
                <View>
                    <Text size="small" tone="ink3">{t("net")}</Text>
                    <Text>{amount(item.net)}</Text>
                    <Text size="small" tone="ink3">{t("netNote", { gross: amount(item.gross), rate: rate(item.applied_tax_rate), tax: amount(item.tax) })}</Text>
                </View>
                <View>
                    <Text size="small" tone="ink3">{t("receive")}</Text>
                    <Text font="strong">{amount(item.total)}</Text>
                    <Text size="small" tone="ink3">{t("principal", { amount: amount(item.principal) })}</Text>
                </View>
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 20 }}>
                    {mature && <LinkButton label={t("renew")} spoken={`${t("renew")}: ${item.bank}`} onPress={() => router.push({ pathname: "/vadeli-hesap", params: { renew: item.id } })} />}
                    <LinkButton label={close} spoken={`${close}: ${item.bank}`} onPress={() => router.push({ pathname: "/vadeli-kapat", params: { id: item.id } })} />
                    <LinkButton label={t("edit")} spoken={`${t("edit")}: ${item.bank}`} onPress={() => router.push({ pathname: "/vadeli-hesap", params: { id: item.id } })} />
                </View>
            </View>
        </Sheet>
    );
}

function Closed({ item }: { item: TermDeposit }) {
    const t = useTranslations("deposit");
    const tError = useTranslations("mobile.error");
    const { date, money, signed } = useFormat();
    const { busy, act } = useWrite();
    const reopen = () => {
        if (busy === null) void act({ name: "reopen", send: () => request("PUT", `/term-deposits/${item.id}/reopen`), done: t("toast.reopened"), failed: tError("failed") });
    };
    const remove = async () => {
        if (busy !== null || !(await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) return;
        await act({ name: "delete", send: () => request("DELETE", `/term-deposits/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
    };
    return (
        <Sheet title={item.bank}>
            <View style={{ padding: 16, gap: 8 }}>
                <Text>{t("closedOn", { date: date(item.closed_on ?? item.matures_on), total: money(item.received ?? 0, item.currency) })}</Text>
                <Text size="small" tone="ink3">{t("gain", { amount: signed(item.gain ?? 0, item.currency) })}</Text>
                <View style={{ flexDirection: "row", columnGap: 20 }}>
                    <LinkButton label={t("reopen")} spoken={`${t("reopen")}: ${item.bank}`} onPress={reopen} />
                    <LinkButton tone="danger" label={t("delete")} spoken={`${t("delete")}: ${item.bank}`} onPress={() => void remove()} />
                </View>
            </View>
        </Sheet>
    );
}
