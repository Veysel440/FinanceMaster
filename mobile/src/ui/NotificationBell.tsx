import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import type { NotificationPage } from "@/api/types";
import { useColors } from "@/theme";
import { Bell } from "./icons";
import { IconButton } from "./index";

/** Özet sayfasındaki zil; okunmamış bildirim varsa noktalıdır. Sayı alınamazsa yalnızca zil görünür. */
export function NotificationBell() {
    const t = useTranslations("notifications");
    const colors = useColors();
    const { data: unread = 0 } = useQuery({
        queryKey: ["ledger", "notifications", "unread"],
        queryFn: async ({ signal }) => (await request<NotificationPage>("GET", "/notifications", { signal })).meta.unread,
    });
    return (
        <IconButton label={unread > 0 ? `${t("title")}. ${t("unreadNote", { count: unread })}` : t("title")} onPress={() => router.push("/bildirimler")}>
            <Bell size={22} color={colors.ink2} />
            {unread > 0 && <View style={{ position: "absolute", top: 10, right: 10, width: 10, height: 10, borderRadius: 5, borderWidth: 2, borderColor: colors.paper, backgroundColor: colors.accent }} />}
        </IconButton>
    );
}
