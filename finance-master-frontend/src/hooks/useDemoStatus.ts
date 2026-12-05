"use client";

import { useQuery } from "@tanstack/react-query";
import api, { unwrap } from "@/api/axios";

export type DemoStatus = { enabled: boolean; ttl_hours: number };

/** Demo modunun açık olup olmadığı; oturum gerektirmez. Hata olursa kapalı sayılır. */
export function useDemoStatus() {
    return useQuery({
        queryKey: ["demo-status"],
        queryFn: async (): Promise<DemoStatus> => {
            try {
                return unwrap<DemoStatus>(await api.get("/demo"));
            } catch {
                return { enabled: false, ttl_hours: 0 };
            }
        },
        staleTime: 10 * 60_000,
    });
}
