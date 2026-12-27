import { useInfiniteQuery, useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { privateText } from "@shared/utils/privateText.ts";
import { request } from "@/api/client";
import type { AppNotification, NotificationPage } from "@/api/types";
import { useFormat, usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, Empty, LinkButton, Loaded, Sheet, Text, useErrorText } from "@/ui";
import { notify } from "@/ui/confirm";
import { ChevronRight } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { notificationScreen } from "@/utils/notificationScreen";

/** Uygulama içi bildirimler; web'dekiyle aynı liste. */
export default function Notifications() {
    const t = useTranslations("notifications");
    const tMobile = useTranslations("mobile.nav");
    const client = useQueryClient();
    const errorText = useErrorText();
    const [busy, setBusy] = useState(false);
    const list = useInfiniteQuery({
        queryKey: ["ledger", "notifications", "list"],
        queryFn: ({ pageParam, signal }) => request<NotificationPage>("GET", "/notifications", { query: { page: pageParam }, signal }),
        initialPageParam: 1,
        getNextPageParam: ({ meta }) => (meta.current_page < meta.last_page ? meta.current_page + 1 : undefined),
    });
    const items = list.data?.pages.flatMap((p) => p.data) ?? [];
    const unread = list.data?.pages[0].meta.unread ?? 0;

    const mark = async (path: string) => {
        setBusy(true);
        try {
            await request("POST", path);
            await client.invalidateQueries({ queryKey: ["ledger", "notifications"] });
        } catch (e) {
            notify(errorText(e, t("toast.updateFailed")));
        } finally {
            setBusy(false);
        }
    };
    const open = (item: AppNotification) => {
        if (!item.read) void mark(`/notifications/${encodeURIComponent(item.id)}/read`);
        const screen = notificationScreen(item.url);
        if (screen) router.push(screen);
    };

    return (
        <Page back title={t("title")} onRefresh={list.refetch}>
            <Loaded query={list}>
                {() => (
                    <>
                        <Text tone="ink2">{unread > 0 ? t("unreadNote", { count: unread }) : t("note")}</Text>
                        {unread > 0 && <Button variant="quiet" label={t("markAllRead")} busy={busy} onPress={() => void mark("/notifications/read-all")} />}
                        <Sheet>
                            {items.length === 0 && <Empty title={t("empty.title")} hint={t("empty.hint")} />}
                            {items.map((item) => <Row key={item.id} item={item} onPress={() => open(item)} />)}
                            {list.hasNextPage && <View style={{ paddingHorizontal: 16 }}><LinkButton label={tMobile("older")} onPress={() => void list.fetchNextPage()} /></View>}
                        </Sheet>
                    </>
                )}
            </Loaded>
        </Page>
    );
}

function Row({ item, onPress }: { item: AppNotification; onPress: () => void }) {
    const t = useTranslations("notifications");
    const colors = useColors();
    const { time } = useFormat();
    const { hidden } = usePreferences();
    const title = privateText(item.title, hidden);
    const body = privateText(item.body, hidden);
    const linked = notificationScreen(item.url) !== null;
    return (
        <Pressable
            accessibilityRole="button"
            accessibilityLabel={`${item.read ? "" : t("unreadPrefix")}${title}. ${body}`}
            onPress={onPress}
            style={({ pressed }) => ({ flexDirection: "row", gap: 10, paddingHorizontal: 16, paddingVertical: 12, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <View style={{ width: 8, height: 8, marginTop: 8, borderRadius: 4, backgroundColor: item.read ? "transparent" : colors.accent }} />
            <View style={{ flex: 1, gap: 2 }}>
                <Text font={item.read ? "text" : "strong"}>{title}</Text>
                <Text size="small" tone="ink2">{body}</Text>
                {item.created_at && <Text size="small" tone="ink3">{time(item.created_at)}</Text>}
            </View>
            {linked && <View style={{ alignSelf: "center" }}><ChevronRight size={18} color={colors.ink3} /></View>}
        </Pressable>
    );
}
