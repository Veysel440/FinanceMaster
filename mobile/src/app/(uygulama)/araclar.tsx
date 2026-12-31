import { useQuery, useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { Vehicle } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Amount, Button, Empty, Line, LinkButton, LinkRow, Loaded, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Method } from "@/ui/Method";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { decimalText } from "@/utils/assets";
import { SOON } from "@/utils/vehicle";

const LAWS = {
    mtvLaw: "MevzuatNo=197&MevzuatTur=1&MevzuatTertip=5",
    inspectionLaw: "MevzuatNo=36213&MevzuatTur=7&MevzuatTertip=5",
    trafficLaw: "MevzuatNo=2918&MevzuatTur=1&MevzuatTertip=5",
    insuranceLaw: "MevzuatNo=11444&MevzuatTur=7&MevzuatTertip=5",
} as const;

/** Araç takibi (ADR 0089, 0090): son günü en yakın olan üstte. */
export default function VehiclesScreen() {
    const t = useTranslations("vehicle");
    const [showClosed, setShowClosed] = useState(false);
    const vehicles = useQuery({ queryKey: ["ledger", "vehicles"], queryFn: ({ signal }) => getData<Vehicle[]>("/vehicles", undefined, signal) });
    return (
        <Page back title={t("title")} onRefresh={vehicles.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("form.titleNew")} onPress={() => router.push("/arac")} />
            <Loaded query={vehicles}>
                {(items) => {
                    const closed = items.filter((v) => v.closed_on !== null);
                    return (
                        <>
                            {closed.length === items.length && <Sheet><Empty title={t("empty")} hint={t("emptyText")} /></Sheet>}
                            {items.filter((v) => v.closed_on === null).map((v) => <Tracked key={v.id} item={v} />)}
                            {closed.length > 0 && <LinkButton label={t("closedTitle", { count: closed.length })} expanded={showClosed} onPress={() => setShowClosed(!showClosed)} />}
                            {showClosed && closed.length > 0 && <Sheet>{closed.map((v) => <Closed key={v.id} item={v} />)}</Sheet>}
                        </>
                    );
                }}
            </Loaded>
            <Method title={t("rules.title")} paragraphs={[t("rules.mtv"), t("rules.inspection"), t("rules.late"), t("rules.insurance"), t("rules.exhaust"), t("rules.advice")]}>
                {(Object.keys(LAWS) as (keyof typeof LAWS)[]).map((key) => <LinkButton key={key} label={t(`rules.${key}`)} onPress={() => void Linking.openURL(`https://www.mevzuat.gov.tr/mevzuat?${LAWS[key]}`)} />)}
            </Method>
        </Page>
    );
}

function useClose({ id }: Vehicle) {
    const t = useTranslations("vehicle");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    return (closed: boolean) => {
        if (busy === null) void act({ name: "close", send: () => request("PUT", `/vehicles/${id}/closed`, { body: { closed } }), done: t(closed ? "toast.closed" : "toast.reopened"), failed: tError("failed") });
    };
}

function Tracked({ item }: { item: Vehicle }) {
    const t = useTranslations("vehicle");
    const { date, money } = useFormat();
    const close = useClose(item);
    return (
        <Sheet title={item.name}>
            {item.deadlines.map(({ kind, until, left }) => {
                const label = t(`rows.${kind}`);
                if (until === null || left === null) return <Line key={kind} label={label} hint={t("noDate")}>{null}</Line>;
                if (left < 0) return <Line key={kind} label={label}><Text tone="danger" font="strong" style={{ flexShrink: 1, textAlign: "right" }}>{t("ended", { date: date(until) })}</Text></Line>;
                const hint = [date(until), kind === "mtv" && item.mtv_amount !== null && money(item.mtv_amount, "TRY")].filter(Boolean).join(" · ");
                return <Line key={kind} label={label} hint={hint}><Text font="strong" tone={left <= SOON ? "accent" : "ink"}>{t("left", { count: left })}</Text></Line>;
            })}
            <View style={{ padding: 16, gap: 14 }}>
                <Tax item={item} />
                <Cost item={item} />
                <Fuel item={item} />
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 20 }}>
                    <LinkButton label={t("edit")} spoken={`${t("edit")}: ${item.name}`} onPress={() => router.push({ pathname: "/arac", params: { id: item.id } })} />
                    <LinkButton label={t("close")} spoken={`${t("close")}: ${item.name}`} onPress={() => close(true)} />
                </View>
            </View>
        </Sheet>
    );
}

/** Günü gelen MTV taksitinin ödendi işareti; ödeme yapmaz, gider yazmaz. */
function Tax({ item }: { item: Vehicle }) {
    const t = useTranslations("vehicle");
    const tError = useTranslations("mobile.error");
    const client = useQueryClient();
    const { date } = useFormat();
    const { busy, act } = useWrite();
    if (item.mtv_current === null) return null;
    const { due, paid } = item.mtv_current;
    const label = t(paid ? "mtv.undo" : "mtv.pay");
    const mark = async () => {
        if (busy !== null) return;
        await act({ name: "mtv", send: () => request("PUT", `/vehicles/${item.id}/mtv`, { body: { due, paid: !paid } }), done: t(paid ? "toast.mtvUnpaid" : "toast.mtvPaid"), failed: tError("failed") });
        // Taksitin günü geçmişse işaret reddedilir; ekran yeni taksiti göstersin.
        void client.invalidateQueries({ queryKey: ["ledger", "vehicles"] });
    };
    return (
        <View>
            {paid && <Text size="small" tone="ink2">{t("mtv.paid", { date: date(due) })}</Text>}
            <LinkButton label={label} spoken={`${label}: ${item.name}`} onPress={() => void mark()} />
        </View>
    );
}

function Cost({ item }: { item: Vehicle }) {
    const t = useTranslations("vehicle.cost");
    const tProject = useTranslations("projects.show");
    const { signed } = useFormat();
    const { project_id: project, costs } = item;
    return (
        <View style={{ gap: 4 }}>
            <Text size="small" tone="ink3">{t("title")}</Text>
            {project === null && <Text tone="ink2">{t("noProject")}</Text>}
            {project !== null && costs.length === 0 && <Text tone="ink2">{t("empty")}</Text>}
            {costs.map((c) => (
                <View key={c.currency}>
                    <Text font="strong">{c.monthly === null ? t("total", { amount: signed(c.net, c.currency) }) : t("monthly", { amount: signed(c.monthly, c.currency) })}</Text>
                    <Text size="small" tone="ink3">{c.monthly === null ? tProject("noFullMonth") : tProject("averaged", { count: c.averaged_months })}</Text>
                </View>
            ))}
            {project !== null && <LinkButton label={t("project", { name: item.project ?? "" })} onPress={() => router.push({ pathname: "/proje", params: { id: project } })} />}
        </View>
    );
}

/** Tüketim, kilometre başına maliyet ve son yakıt kayıtları (ADR 0090). */
function Fuel({ item }: { item: Vehicle }) {
    const t = useTranslations("vehicle.fuel");
    const colors = useColors();
    const { locale } = usePreferences();
    const { date, signed } = useFormat();
    const [open, setOpen] = useState(false);
    const number = (value: string | number) => decimalText(String(value), locale);
    const fuel = item.fuel;
    return (
        <View style={{ gap: 4 }}>
            <Text size="small" tone="ink3">{t("title")}</Text>
            {fuel === null || fuel.average === null ? (
                <Text tone="ink2">{t(fuel === null ? "empty" : "needFull")}</Text>
            ) : (
                <View>
                    <Text font="strong">{t("average", { litres: number(fuel.average) })}</Text>
                    <Text size="small" tone="ink3">{[t("over", { km: number(fuel.km) }), fuel.latest !== null && fuel.latest !== fuel.average && t("latest", { litres: number(fuel.latest) })].filter(Boolean).join(" · ")}</Text>
                </View>
            )}
            {fuel?.currency && fuel.per_km !== null && <Text font="strong">{t("perKm", { amount: signed(fuel.per_km, fuel.currency) })}</Text>}
            {fuel?.currency && fuel.total_per_km !== null && (
                <View>
                    <Text font="strong">{t("totalPerKm", { amount: signed(fuel.total_per_km, fuel.currency) })}</Text>
                    <Text size="small" tone="ink3">{t("totalOver", { from: date(fuel.from), to: date(fuel.to), km: number(fuel.total_km) })}</Text>
                </View>
            )}
            {fuel && <LinkButton label={t("list", { count: fuel.count })} expanded={open} onPress={() => setOpen(!open)} />}
            {fuel && open && (
                <View style={{ borderTopWidth: 1, borderColor: colors.rule, marginHorizontal: -16 }}>
                    {fuel.fills.map((f) => (
                        <LinkRow
                            key={f.transaction_id}
                            label={date(f.date)}
                            detail={[`${number(f.km)} km`, `${number(f.litres)} L`, !f.full && t("partial")].filter(Boolean).join(" · ")}
                            onPress={() => router.push({ pathname: "/kayit", params: { id: f.transaction_id } })}
                        >
                            <Amount value={f.amount} currency={f.currency} />
                        </LinkRow>
                    ))}
                </View>
            )}
            <LinkButton label={t("add")} spoken={`${t("add")}: ${item.name}`} onPress={() => router.push({ pathname: "/kayit", params: { vehicle: item.id } })} />
        </View>
    );
}

function Closed({ item }: { item: Vehicle }) {
    const t = useTranslations("vehicle");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date } = useFormat();
    const close = useClose(item);
    const { busy, act } = useWrite();
    const remove = async () => {
        if (busy === null && (await confirm(t("confirmDelete"), { yes: t("delete"), no: t("form.cancel") }))) {
            await act({ name: "delete", send: () => request("DELETE", `/vehicles/${item.id}`), done: t("toast.deleted"), failed: tError("failed") });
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
