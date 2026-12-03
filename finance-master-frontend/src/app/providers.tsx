"use client";

import React, { useState } from "react";
import { QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { Toaster } from "react-hot-toast";
import { AuthProvider } from "@/context/AuthContext";
import I18nProvider from "@/i18n/I18nProvider";
import SkipLink from "@/components/SkipLink";

/** İstemci tarafı sağlayıcılar: sorgu önbelleği, oturum, dil ve bildirim balonları. */
export default function Providers({ children }: { children: React.ReactNode }) {
    // Her tarayıcı oturumu kendi önbelleğini alır; sunucuda paylaşılmaz.
    const [queryClient] = useState(
        () =>
            new QueryClient({
                defaultOptions: {
                    queries: {
                        // Sayfalar arası geçişte veri 30 sn taze sayılır; yazma işlemleri
                        // ilgili anahtarları ayrıca geçersiz kılar.
                        staleTime: 30_000,
                        retry: 1,
                        refetchOnWindowFocus: true,
                    },
                },
            }),
    );

    return (
        <QueryClientProvider client={queryClient}>
            <AuthProvider>
                <I18nProvider>
                    <SkipLink />
                    {children}
                </I18nProvider>
                <Toaster
                    position="top-center"
                    toastOptions={{
                        style: {
                            background: "var(--sheet)",
                            color: "var(--ink)",
                            border: "1px solid var(--rule-strong)",
                            borderRadius: 4,
                            boxShadow: "0 8px 24px -12px rgb(0 0 0 / 0.35)",
                            fontSize: "0.9rem",
                        },
                        success: { iconTheme: { primary: "var(--income)", secondary: "var(--sheet)" } },
                        error: { iconTheme: { primary: "var(--danger)", secondary: "var(--sheet)" } },
                    }}
                />
            </AuthProvider>
        </QueryClientProvider>
    );
}
