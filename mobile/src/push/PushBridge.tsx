import { useQueryClient } from "@tanstack/react-query";
import { router } from "expo-router";
import { useEffect } from "react";
import { request } from "@/api/client";
import { notificationScreen } from "@/utils/notificationScreen";
import { useNotifications } from "./device";
import { registerPhone, usePush } from "./usePush";

/** Dokunulan bildirimin ekranını açar; açılışta telefonun adresini tazeler (yeniden kurulunca değişir). */
export function PushBridge() {
    const client = useQueryClient();
    const { enabled } = usePush();

    useEffect(() => {
        // Olmazsa sonraki açılışta yeniden denenir; eski adres çalışıyorsa bildirim zaten gelir.
        if (enabled) registerPhone().catch(() => undefined);
    }, [enabled]);

    const refresh = () => client.invalidateQueries({ queryKey: ["ledger", "notifications"] });
    useNotifications({
        onReceived: () => void refresh(),
        onTapped: ({ id, url }) => {
            router.push(notificationScreen(typeof url === "string" ? url : null) ?? "/bildirimler");
            // Okundu yazılamazsa bildirim listede okunmamış kalır.
            if (typeof id === "string") request("POST", `/notifications/${encodeURIComponent(id)}/read`).then(refresh, () => undefined);
        },
    });
    return null;
}
