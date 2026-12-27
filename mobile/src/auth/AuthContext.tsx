import { useQuery, useQueryClient } from "@tanstack/react-query";
import React, { createContext, useCallback, useContext, useEffect, useMemo, useState } from "react";
import { Platform } from "react-native";
import { getData, request, setSession } from "@/api/client";
import type { User } from "@/api/types";
import type { Locale } from "@/i18n/messages";
import { read, write } from "./vault";

type Session = { token: string; user: User };
type Challenge = { two_factor: true; challenge: string };

/** Girişin ikinci adımı: doğrulayıcı kodu ya da kurtarma kodu. */
export type TwoFactorAnswer = { code: string } | { recovery_code: string };

export type Registration = { name: string; email: string; password: string; password_confirmation: string; locale: Locale };

type Auth = {
    user: User | null;
    /** Saklı oturum okunurken ya da kullanıcı ilk kez istenirken. */
    loading: boolean;
    /** Oturum var ama sunucuya ulaşılamadı; çıkış yapılmaz, yeniden denenir. */
    failed: boolean;
    retry: () => void;
    /** Oturum telefondan okundu, şimdi açılmadı: uygulama kilidi yalnızca bunu kapalı başlatır. */
    restored: boolean;
    /** İki adımlı doğrulama açıksa oturum açılmaz, doğrulama belirteci döner. */
    login: (email: string, password: string, locale: Locale) => Promise<string | null>;
    completeTwoFactor: (challenge: string, answer: TwoFactorAnswer, locale: Locale) => Promise<void>;
    register: (registration: Registration) => Promise<void>;
    startDemo: (locale: Locale) => Promise<void>;
    logout: () => Promise<void>;
};

export const ME_KEY = ["me"] as const;

const AuthContext = createContext<Auth | null>(null);

export function AuthProvider({ children }: { children: React.ReactNode }) {
    const client = useQueryClient();
    // undefined: güvenli depo henüz okunmadı.
    const [token, setToken] = useState<string | null | undefined>(undefined);
    const [restored, setRestored] = useState(false);

    const close = useCallback(async () => {
        setSession(null);
        setToken(null);
        // Önceki kullanıcının verisi bellekte kalmasın.
        client.clear();
        await write("token", null);
    }, [client]);

    const open = useCallback(
        async (session: Session) => {
            await write("token", session.token);
            setSession(session.token, () => void close());
            client.setQueryData(ME_KEY, session.user);
            setRestored(false);
            setToken(session.token);
        },
        [client, close],
    );

    useEffect(() => {
        void read("token").then((saved) => {
            if (saved !== null) setSession(saved, () => void close());
            setRestored(saved !== null);
            setToken(saved);
        });
    }, [close]);

    const me = useQuery({
        queryKey: ME_KEY,
        queryFn: ({ signal }) => getData<User>("/profile", undefined, signal),
        enabled: typeof token === "string",
        staleTime: 5 * 60_000,
    });
    const { refetch } = me;

    const value = useMemo<Auth>(
        () => ({
            user: token ? (me.data ?? null) : null,
            loading: token === undefined || (token !== null && me.isPending),
            failed: !!token && me.isError && !me.data,
            retry: () => void refetch(),
            restored,
            login: async (email, password, locale) => {
                const { data } = await request<{ data: Session | Challenge }>("POST", "/login", {
                    body: { email, password, locale, device_name: Platform.OS === "ios" ? "iPhone / iPad" : "Android" },
                });
                if ("two_factor" in data) return data.challenge;
                await open(data);
                return null;
            },
            completeTwoFactor: async (challenge, answer, locale) => {
                await open((await request<{ data: Session }>("POST", "/two-factor-challenge", { body: { challenge, ...answer, locale } })).data);
            },
            register: async (registration) => {
                await open((await request<{ data: Session }>("POST", "/register", { body: registration })).data);
            },
            startDemo: async (locale) => {
                await open((await request<{ data: Session }>("POST", "/demo", { body: { locale } })).data);
            },
            logout: async () => {
                try {
                    await request("POST", "/logout");
                } catch {
                    // Sunucuya ulaşılamasa da telefondaki oturum kapanır; belirteç süresi dolunca geçersizleşir.
                } finally {
                    await close();
                }
            },
        }),
        [token, restored, me.data, me.isPending, me.isError, refetch, open, close],
    );

    return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth(): Auth {
    const value = useContext(AuthContext);
    if (value === null) throw new Error("useAuth, AuthProvider içinde kullanılmalı");
    return value;
}
