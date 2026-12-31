import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Warranty } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, Line, LinkButton, Loaded, Sheet, Tag, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";

const LAW = "https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=6502&MevzuatTur=1&MevzuatTertip=5";
const REGULATION = "https://www.mevzuat.gov.tr/mevzuat?MevzuatNo=20237&MevzuatTur=7&MevzuatTertip=5";

/** Garanti ve iade takibi (ADR 0086): son günü en yakın olan üstte. */
export default function WarrantiesScreen() {
    const t = useTranslations("warranty");
    const [showClosed, setShowClosed] = useState(false);
    const warranties = useQuery({ queryKey: ["ledger", "warranties"], queryFn: ({ signal }) => getData<Warranty[]>("/warranties", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={warranties.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("form.titleNew")} onPress={() => router.push("/garanti")} />
            <Loaded query={warranties}>
                {(items) => {
                    const closed = items.filter((w) => w.closed_on !== null);
                    return (
                        <>
                            {closed.length === items.length && <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet>}
                            {items.filter((w) => w.closed_on === null).map((w) => <Tracked key={w.id} item={w} />)}
                            {closed.length > 0 && <LinkButton label={t("closedTitle", { count: closed.length })} expanded={showClosed} onPress={() => setShowClosed(!showClosed)} />}
                            {showClosed && closed.length > 0 && <Sheet>{closed.map((w) => <Closed key={w.id} item={w} />)}</Sheet>}
                        </>
                    );
                }}
            </Loaded>
            <Method title={t("rules.title")} paragraphs={[t("rules.return"), t("rules.exceptions"), t("rules.warranty"), t("rules.defect"), t("rules.advice")]}>
                <LinkButton label={t("rules.law")} onPress={() => void Linking.openURL(LAW)} />
                <LinkButton label={t("rules.regulation")} onPress={() => void Linking.openURL(REGULATION)} />
            </Method>
        </Page>
    );
}

function useClose({ id }: Warranty) {
    const t = useTranslations("warranty");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    return (closed: boolean) => {
        if (busy === null) void act({ name: "close", send: () => request("PUT", `/warranties/${id}/closed`, { body: { closed } }), done: t(closed ? "toast.closed" : "toast.reopened"), failed: tError("failed") });
    };
}

function Tracked({ item }: { item: Warranty }) {
    const t = useTranslations("warranty");
    const { date } = useFormat();
    const close = useClose(item);
    const purchase = item.transaction_id;
    return (
        <Sheet title={item.name} aside={<Tag>{t(item.online ? "online" : "store")}</Tag>}>
            <Deadline label={t("return")} until={item.return_until} left={item.return_left} soon={3} none={t(item.return_days === 0 ? "noReturn" : "unknownReturn")} />
            <Deadline label={t("warranty")} until={item.warranty_until} left={item.warranty_left} soon={30} none={t("noWarranty")} />
            <View style={{ padding: 16, gap: 4 }}>
                <Text size="small" tone="ink3">{[item.seller, t("delivered", { date: date(item.delivered_on) })].filter(Boolean).join(" · ")}</Text>
                {item.repair_days > 0 && item.warranty_until !== null && <Text size="small" tone="ink3">{t("repair", { count: item.repair_days })}</Text>}
                {item.seller_proves_until !== null && <Text size="small" tone="ink3">{t("sellerProves", { date: date(item.seller_proves_until) })}</Text>}
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 20 }}>
                    <LinkButton label={t("edit")} spoken={`${t("edit")}: ${item.name}`} onPress={() => router.push({ pathname: "/garanti", params: { id: item.id } })} />
                    <LinkButton label={t("close")} spoken={`${t("close")}: ${item.name}`} onPress={() => close(true)} />
                    {purchase !== null && <LinkButton label={t("purchase")} spoken={`${t("purchase")}: ${item.name}`} onPress={() => router.push({ pathname: "/kayit", params: { id: purchase } })} />}
                </View>
            </View>
        </Sheet>
    );
}

/** Son güne kalan süre; az kaldıysa vurgulanır. */
function Deadline({ label, until, left, soon, none }: { label: string; until: string | null; left: number | null; soon: number; none: string }) {
    const t = useTranslations("warranty");
    const { date } = useFormat();
    if (until === null || left === null) return <Line label={label} hint={none}>{null}</Line>;
    if (left < 0) return <Line label={label} hint={t("ended", { date: date(until) })}>{null}</Line>;
    return <Line label={label} hint={t("until", { date: date(until) })}><Text font="strong" tone={left <= soon ? "accent" : "ink"}>{t("left", { count: left })}</Text></Line>;
}

function Closed({ item }: { item: Warranty }) {
    const t = useTranslations("warranty");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date } = useFormat();
    const close = useClose(item);
    const { busy, act } = useWrite();
    const remove = async () => {
        if (busy === null && (await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) {
            await act({ name: "delete", send: () => request("DELETE", `/warranties/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
        }
    };
    return (
        <View style={{ paddingHorizontal: 16, paddingVertical: 10, borderBottomWidth: 1, borderColor: colors.rule }}>
            <Text>{item.name}</Text>
            {item.closed_on !== null && <Text size="small" tone="ink3">{t("closedOn", { date: date(item.closed_on) })}</Text>}
            <View style={{ flexDirection: "row", columnGap: 20 }}>
                <LinkButton label={t("reopen")} spoken={`${t("reopen")}: ${item.name}`} onPress={() => close(false)} />
                <LinkButton tone="danger" label={t("delete")} spoken={`${t("delete")}: ${item.name}`} onPress={() => void remove()} />
            </View>
        </View>
    );
}
