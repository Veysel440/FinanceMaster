import { useInfiniteQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { Insight, InsightPage } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { Button, LinkButton, Loaded, Segments, Sheet, Tag, Text } from "@/ui";
import { Checklist } from "@/ui/Checklist";
import { Page } from "@/ui/Page";
import { useWrite } from "@/ui/useWrite";
import { isoDate } from "@/utils/format";
import { notificationScreen } from "@/utils/notificationScreen";
import { INSIGHT_GROUPS, insightText } from "@/utils/planning";

/** Sekme → API'deki durum. */
const TABS = { acik: "open", ertelenen: "snoozed", gizlenen: "dismissed" } as const;
type Tab = keyof typeof TABS;

/** FinancialInsights::SNOOZE_DAYS */
const SNOOZE_DAYS = [7, 30];

/** Kayıtlardan sabit kurallarla çıkarılan gözlemler (ADR 0062). Metni sunucu yazar. */
export default function InsightsScreen() {
    const t = useTranslations("insights");
    const tError = useTranslations("mobile.error");
    const tNav = useTranslations("mobile.nav");
    const [tab, setTab] = useState<Tab>("acik");
    const { busy, act } = useWrite();
    const list = useInfiniteQuery({
        queryKey: ["ledger", "insights", tab],
        queryFn: ({ pageParam, signal }) => request<InsightPage>("GET", "/insights", { query: { status: TABS[tab], page: pageParam }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    });

    return (
        <Page back title={t("title")} onRefresh={list.refetch}>
            <Text tone="ink2">{t("note")}</Text>
            <Button variant="quiet" label={t("refresh")} busy={busy !== null} onPress={() => void act({ name: "refresh", send: () => request("POST", "/insights/refresh"), done: t("refreshed"), failed: tError("failed") })} />
            <Segments<Tab> label={t("tabs.label")} value={tab} onChange={setTab} options={(Object.keys(TABS) as Tab[]).map((value) => ({ value, label: t(`tabs.${value}`) }))} />
            <Loaded query={list}>
                {({ pages }) => {
                    const items = pages.flatMap((p) => p.data);
                    const { muted } = pages[0].meta;
                    return (
                        <>
                            {items.length === 0 && <Sheet><Text tone="ink2" style={{ padding: 16 }}>{t(`empty.${tab}`)}</Text></Sheet>}
                            {items.map((insight) => <Card key={insight.id} insight={insight} open={tab === "acik"} />)}
                            {list.hasNextPage && <LinkButton label={tNav("older")} onPress={() => void list.fetchNextPage()} />}
                            <Topics key={muted.join()} muted={muted} />
                        </>
                    );
                }}
            </Loaded>
        </Page>
    );
}

function Card({ insight: i, open }: { insight: Insight; open: boolean }) {
    const t = useTranslations("insights");
    const tError = useTranslations("mobile.error");
    const { date } = useFormat();
    const { hidden } = usePreferences();
    const { busy, act } = useWrite();
    const title = insightText(i.title, hidden);
    const screen = notificationScreen(i.action.path);
    const when = i.snoozed_until !== null && i.status === "snoozed" ? t("until", { date: date(i.snoozed_until) }) : i.created_at !== null && t("created", { date: date(isoDate(new Date(i.created_at))) });

    const change = (action: "read" | "snooze" | "dismiss" | "restore", done: string, body?: { days: number }) => {
        if (busy === null) void act({ name: action, send: () => request("POST", `/insights/${i.id}/${action}`, { body }), done, failed: tError("failed") });
    };
    const link = (label: string, onPress: () => void) => <LinkButton key={label} label={label} spoken={`${label}: ${title}`} onPress={onPress} />;

    return (
        <Sheet>
            <View style={{ padding: 16, paddingBottom: 6, gap: 6 }}>
                <Text size="title" font="serif" accessibilityRole="header">{title}</Text>
                <View style={{ flexDirection: "row", gap: 6 }}>
                    <Tag tone={i.severity === "high" ? "danger" : "ink2"}>{t(`severity.${i.severity}`)}</Tag>
                    {i.status === "new" && <Tag tone="accent">{t("isNew")}</Tag>}
                </View>
                <Text tone="ink2" style={{ lineHeight: 23 }}>{insightText(i.description, hidden)}</Text>
                <Text size="small" tone="ink3">{i.basis} {when}{when && "."}</Text>
                <View style={{ flexDirection: "row", flexWrap: "wrap", columnGap: 18 }}>
                    {/* Sunucu uygulamadan yeniyse bilinmeyen sayfaya bağlantı verilmez. */}
                    {screen && <LinkButton tone="accent" label={i.action.label} spoken={`${i.action.label}: ${title}`} onPress={() => router.push(screen)} />}
                    {open ? (
                        <>
                            {i.status === "new" && link(t("read"), () => change("read", t("read")))}
                            {SNOOZE_DAYS.map((days) => link(t("snooze", { days }), () => change("snooze", t("snoozed", { days }), { days })))}
                            {link(t("dismiss"), () => change("dismiss", t("dismissed")))}
                        </>
                    ) : (
                        link(t("restore"), () => change("restore", t("restored")))
                    )}
                </View>
            </View>
        </Sheet>
    );
}

/** Gösterilecek konular; sunucu kapalı olanları saklar. */
function Topics({ muted }: { muted: string[] }) {
    const t = useTranslations("insights.preferences");
    const tError = useTranslations("mobile.error");
    const { busy, act } = useWrite();
    const [shown, setShown] = useState<string[]>(INSIGHT_GROUPS.filter((g) => !muted.includes(g)));
    const save = () => act({ name: "topics", send: () => request("PUT", "/insights/preferences", { body: { muted: INSIGHT_GROUPS.filter((g) => !shown.includes(g)) } }), done: t("saved"), failed: tError("failed") });
    return (
        <Sheet title={t("title")}>
            <View style={{ padding: 16, gap: 14 }}>
                <Checklist items={INSIGHT_GROUPS.map((g) => ({ value: g as string, label: t(`group.${g}`) }))} chosen={shown} onChange={setShown} />
                <Button variant="quiet" label={t("save")} busy={busy !== null} onPress={() => void save()} />
            </View>
        </Sheet>
    );
}
