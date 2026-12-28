import { useQuery, useQueryClient } from "@tanstack/react-query";
import { Platform } from "react-native";
import { useTranslations } from "use-intl";
import { getData, request } from "@/api/client";
import type { PushDevice } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { address, allowed, askPermission, supported } from "./device";

const KEY = ["push-device"] as const;

/** Bu telefonun adresini sunucuya yazar; tekrarı zararsızdır. */
export async function registerPhone(): Promise<void> {
    await request("PUT", "/profile/push-device", { body: { token: await address(), platform: Platform.OS } });
}

/** Bu telefonun anlık bildirim ayarı (ADR 0083). Sunucu ya da derleme desteklemiyorsa `available` false'tur. */
export function usePush() {
    const client = useQueryClient();
    const { user } = useAuth();
    const t = useTranslations("mobile.push");
    const { data } = useQuery({
        queryKey: KEY,
        queryFn: async ({ signal }) => {
            const saved = await getData<PushDevice>("/profile/push-device", undefined, signal);
            // İzin sonradan telefonun ayarlarından kapatılmış olabilir.
            return { ...saved, enabled: saved.enabled && (await allowed()) };
        },
        enabled: supported && user !== null && !user.is_demo,
    });

    return {
        available: data?.available ?? false,
        enabled: data?.enabled ?? false,
        /** İzin verilmediyse false döner; sunucuya yazılamazsa hata atar. */
        change: async (next: boolean): Promise<boolean> => {
            if (next) {
                if (!(await askPermission(t("label")))) return false;
                await registerPhone();
            } else {
                await request("DELETE", "/profile/push-device");
            }
            client.setQueryData(KEY, { available: true, enabled: next });
            return true;
        },
    };
}
