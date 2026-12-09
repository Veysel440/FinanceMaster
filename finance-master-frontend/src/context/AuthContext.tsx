"use client";

import { useQuery, useQueryClient } from "@tanstack/react-query";
import { AxiosError } from "axios";
import React, { createContext, useCallback, useContext } from "react";
import api, { authClient, unwrap } from "@/api/axios";

export type User = {
    id: number;
    name: string;
    email: string;
    profile_photo_url: string | null;
    currency: "TRY" | "USD" | "EUR";
    locale: "tr" | "en";
    /** Son ödemeden kaç gün önce hatırlatılır; 0 kapalı. */
    payment_reminder_days?: number;
    /** Olağandışı harcama uyarısı açık mı? */
    spending_alerts?: boolean;
    /** Düzenli ödeme bulununca kural önerisi bildirilsin mi? */
    recurring_suggestions?: boolean;
    /** Yeni TÜFE açıklanınca kişisel enflasyon bildirilsin mi? */
    inflation_notifications?: boolean;
    pending_email?: string | null;
    /** Demo modunda açılmış geçici hesap. */
    is_demo?: boolean;
    /** İki adımlı doğrulama açık mı? */
    two_factor_enabled?: boolean;
    /** Hesap silinmek üzere işaretlendiyse silineceği an (ISO 8601). */
    deletion_scheduled_for?: string | null;
    created_at?: string;
};

type RegisterInput = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
};

/** Şifre doğru ama iki adımlı doğrulama bekleniyor: giriş henüz tamamlanmadı. */
export type TwoFactorPending = { challenge: string; expiresIn: number };

/** Girişin ikinci adımı: doğrulayıcı kodu ya da kurtarma kodu. */
export type TwoFactorAnswer = { code: string } | { recovery_code: string };

type AuthContextType = {
    user: User | null;
    loading: boolean;
    /** İki adımlı doğrulama açıksa oturum açılmaz, doğrulama belirteci döner. */
    login: (email: string, password: string) => Promise<TwoFactorPending | null>;
    completeTwoFactor: (challenge: string, answer: TwoFactorAnswer) => Promise<void>;
    register: (input: RegisterInput) => Promise<void>;
    startDemo: (locale: "tr" | "en") => Promise<void>;
    logout: () => Promise<void>;
    refreshUser: () => Promise<void>;
};

const AuthContext = createContext<AuthContextType | undefined>(undefined);

/** Oturumdaki kullanıcının önbellek anahtarı. */
export const ME_KEY = ["me"] as const;

/** Oturum yoksa (401/419) null döner; diğer hatalar sorgu hatası olarak kalır. */
async function fetchMe(): Promise<User | null> {
    try {
        return unwrap<User>(await api.get("/profile"));
    } catch (err) {
        const status = (err as AxiosError).response?.status;
        if (status === 401 || status === 419) return null;
        throw err;
    }
}

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const queryClient = useQueryClient();
    const me = useQuery({ queryKey: ME_KEY, queryFn: fetchMe, staleTime: 5 * 60_000 });

    const refreshUser = useCallback(async () => {
        await queryClient.invalidateQueries({ queryKey: ME_KEY });
    }, [queryClient]);

    // Oturum açıldıktan sonra kullanıcı her zaman sunucudan yeniden okunur. staleTime
    // verilmezse önbellekteki taze "oturum yok" (null) değeri döner ve sayfa giriş
    // ekranına geri yönlendirilir.
    const loadMe = () => queryClient.fetchQuery({ queryKey: ME_KEY, queryFn: fetchMe, staleTime: 0 });

    // Hatalar çağıran sayfaya iletilir; mesajı sayfa gösterir.
    const login = async (email: string, password: string): Promise<TwoFactorPending | null> => {
        await authClient.get("/sanctum/csrf-cookie");
        const res = unwrap<{ two_factor?: boolean; challenge?: string; expires_in?: number }>(
            await api.post("/login", { email, password }),
        );
        if (res?.two_factor && res.challenge) {
            return { challenge: res.challenge, expiresIn: res.expires_in ?? 300 };
        }
        await loadMe();
        return null;
    };

    // Belirteç yalnızca bellekte tutulur; sayfa yenilenirse kullanıcı yeniden şifre girer.
    const completeTwoFactor = async (challenge: string, answer: TwoFactorAnswer) => {
        await api.post("/two-factor-challenge", { challenge, ...answer });
        await loadMe();
    };

    const register = async (input: RegisterInput) => {
        await authClient.get("/sanctum/csrf-cookie");
        await api.post("/register", input);
        await loadMe();
    };

    // Sunucu örnek verili geçici bir hesap açıp oturumu başlatır (demo modu kapalıysa 404).
    const startDemo = async (locale: "tr" | "en") => {
        await authClient.get("/sanctum/csrf-cookie");
        await api.post("/demo", { locale });
        await loadMe();
    };

    const logout = async () => {
        try {
            await api.post("/logout");
        } finally {
            // Önceki kullanıcının verisi önbellekte kalmasın. queryClient.clear() oturum
            // sorgusunu da siler ve onu izleyen bileşenler eski kullanıcıyı görmeye devam
            // eder; bu yüzden oturum dışındaki her şey silinir, oturum null yapılır.
            queryClient.removeQueries({ predicate: (q) => q.queryKey[0] !== ME_KEY[0] });
            queryClient.setQueryData(ME_KEY, null);
        }
    };

    return (
        <AuthContext.Provider value={{ user: me.data ?? null, loading: me.isPending, login, completeTwoFactor, register, startDemo, logout, refreshUser }}>
            {children}
        </AuthContext.Provider>
    );
};

export function useAuth() {
    const context = useContext(AuthContext);
    if (!context) throw new Error("useAuth, AuthProvider içinde kullanılmalı");
    return context;
}
