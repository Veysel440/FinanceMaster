"use client";

import { useQuery } from "@tanstack/react-query";
import api, { unwrap } from "@/api/axios";

export type RegistrationStatus = { enabled: boolean };

/**
 * Yeni hesap açmanın bu sunucuda açık olup olmadığı; oturum gerektirmez.
 * Yanıt alınamazsa açık sayılır: karar API'dedir, kapalıysa kayıt isteği
 * zaten 403 ile reddedilir ve form o iletiyi gösterir.
 */
export function useRegistrationStatus() {
    return useQuery({
        queryKey: ["registration-status"],
        queryFn: async (): Promise<RegistrationStatus> => {
            try {
                return unwrap<RegistrationStatus>(await api.get("/registration"));
            } catch {
                return { enabled: true };
            }
        },
        staleTime: 10 * 60_000,
    });
}
