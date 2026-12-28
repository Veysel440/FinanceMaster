import { useQuery } from "@tanstack/react-query";
import { router, useLocalSearchParams } from "expo-router";
import React from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { fromMinor, minorOf } from "@shared/utils/money.ts";
import { getData, request } from "@/api/client";
import type { NetWorthItem } from "@/api/types";
import { useFormat } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, IconButton, Loaded, Sheet, Text } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Pencil, Trash2 } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";

/** Elle izlenen varlık ya da borç: bugünkü değer ve değer geçmişi. */
export default function NetWorthItemScreen() {
    const { id = "" } = useLocalSearchParams<{ id: string }>();
    const t = useTranslations("networth");
    const colors = useColors();
    const { date, money } = useFormat();
    const item = useQuery({ queryKey: ["ledger", "net-worth", "items", id], queryFn: ({ signal }) => getData<NetWorthItem>(`/net-worth/items/${encodeURIComponent(id)}`, undefined, signal) });

    return (
        <Page
            back
            title={item.data?.name ?? t("title")}
            onRefresh={item.refetch}
            action={
                item.data && (
                    <IconButton label={t("item.edit")} onPress={() => router.push({ pathname: "/varlik-duzenle", params: { id } })}>
                        <Pencil size={20} color={colors.ink2} />
                    </IconButton>
                )
            }
        >
            <Loaded query={item}>
                {(data) => (
                    <>
                        <View style={{ gap: 6 }}>
                            <Text tone="ink2">{[t(`types.${data.kind}`), data.closed_on && t("list.closedOn", { date: date(data.closed_on) })].filter(Boolean).join(" · ")}</Text>
                            <Text size="small" tone="ink2" font="strong" style={{ paddingTop: 8 }}>{t("item.current")}</Text>
                            <Text size="page" font="serif" style={{ fontVariant: ["lining-nums"] }}>{data.closed_on === null ? money(data.amount, data.currency) : t("item.none")}</Text>
                        </View>
                        <Button label={t("item.addValue")} onPress={() => router.push({ pathname: "/varlik-degeri", params: { id: data.id } })} />
                        <Values item={data} />
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Values({ item }: { item: NetWorthItem }) {
    const t = useTranslations("networth");
    const tNav = useTranslations("common.nav");
    const tError = useTranslations("mobile.error");
    const colors = useColors();
    const { date, money } = useFormat();
    const { busy, act } = useWrite();
    const values = item.values ?? [];

    const remove = async (id: number, day: string) => {
        if (busy !== null || !(await confirm(t("item.confirmDeleteValue", { date: day }), { yes: t("item.deleteValue"), no: tNav("close") }))) return;
        await act({ name: `delete-${id}`, send: () => request("DELETE", `/net-worth/items/${item.id}/values/${id}`), done: t("toast.valueDeleted"), failed: tError("failed") });
    };

    return (
        <Sheet title={t("item.values")}>
            {values.map((value, i) => ({ ...value, change: i === 0 ? 0 : minorOf(value.amount) - minorOf(values[i - 1].amount) })).reverse().map(({ id, valued_on, amount, change }) => (
                <View key={id} style={{ minHeight: 56, paddingLeft: 16, paddingRight: values.length > 1 ? 4 : 16, flexDirection: "row", alignItems: "center", gap: 8, borderBottomWidth: 1, borderColor: colors.rule }}>
                    <Text tone="ink2" style={{ flex: 1 }}>{date(valued_on)}</Text>
                    <View style={{ alignItems: "flex-end", gap: 2, paddingVertical: 8 }}>
                        <Text>{money(amount, item.currency)}</Text>
                        {change !== 0 && <Text size="small" tone="ink3">{change > 0 ? "+" : "−"}{money(fromMinor(change), item.currency)}</Text>}
                    </View>
                    {values.length > 1 && <IconButton label={t("item.deleteValueSr", { date: date(valued_on) })} onPress={() => void remove(id, date(valued_on))}><Trash2 size={18} color={colors.ink3} /></IconButton>}
                </View>
            ))}
        </Sheet>
    );
}
