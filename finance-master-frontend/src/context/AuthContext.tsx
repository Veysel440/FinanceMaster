import React, { createContext, useCallback, useContext, useEffect, useState } from "react";
import api, { authClient, unwrap } from "../api/axios";

export type User = {
    id: number;
    name: string;
    email: string;
    profile_photo_url: string | null;
    currency: "TRY" | "USD" | "EUR";
    locale: "tr" | "en";
    created_at?: string;
};

type RegisterInput = {
    name: string;
    email: string;
    password: string;
    password_confirmation: string;
};

type AuthContextType = {
    user: User | null;
    loading: boolean;
    login: (email: string, password: string) => Promise<void>;
    register: (input: RegisterInput) => Promise<void>;
    logout: () => Promise<void>;
    refreshUser: () => Promise<void>;
};

const AuthContext = createContext<AuthContextType | undefined>(undefined);

export const AuthProvider: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const [user, setUser] = useState<User | null>(null);
    const [loading, setLoading] = useState(true);

    const refreshUser = useCallback(async () => {
        try {
            setUser(unwrap<User>(await api.get("/profile")));
        } catch {
            setUser(null);
        }
    }, []);

    useEffect(() => {
        refreshUser().finally(() => setLoading(false));
    }, [refreshUser]);

    // Hatalar çağıran sayfaya iletilir; mesajı sayfa gösterir.
    const login = async (email: string, password: string) => {
        await authClient.get("/sanctum/csrf-cookie");
        await api.post("/login", { email, password });
        await refreshUser();
    };

    const register = async (input: RegisterInput) => {
        await authClient.get("/sanctum/csrf-cookie");
        await api.post("/register", input);
        await refreshUser();
    };

    const logout = async () => {
        try {
            await api.post("/logout");
        } finally {
            setUser(null);
        }
    };

    return (
        <AuthContext.Provider value={{ user, loading, login, register, logout, refreshUser }}>
            {children}
        </AuthContext.Provider>
    );
};

export function useAuth() {
    const context = useContext(AuthContext);
    if (!context) throw new Error("useAuth, AuthProvider içinde kullanılmalı");
    return context;
}
