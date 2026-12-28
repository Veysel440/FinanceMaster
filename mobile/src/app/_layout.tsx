import "@/i18n/polyfills";
import { PublicSans_400Regular } from "@expo-google-fonts/public-sans/400Regular";
import { PublicSans_600SemiBold } from "@expo-google-fonts/public-sans/600SemiBold";
import { SourceSerif4_600SemiBold } from "@expo-google-fonts/source-serif-4/600SemiBold";
import { focusManager, QueryClient, QueryClientProvider } from "@tanstack/react-query";
import { useFonts } from "expo-font";
import { Stack } from "expo-router";
import * as SplashScreen from "expo-splash-screen";
import { StatusBar } from "expo-status-bar";
import { useEffect, useState } from "react";
import { AppState, Platform, View } from "react-native";
import { ApiError } from "@/api/client";
import { AuthProvider, useAuth } from "@/auth/AuthContext";
import { PreferencesProvider } from "@/i18n/Preferences";
import { LockCover, LockProvider, useLock } from "@/lock/Lock";
import { useColors } from "@/theme";
import { LoadFailed } from "@/ui";

void SplashScreen.preventAutoHideAsync();

// Uygulamaya geri dönülünce ekrandaki veriler tazelenir.
if (Platform.OS !== "web") {
    focusManager.setEventListener((setFocused) => {
        const subscription = AppState.addEventListener("change", (state) => setFocused(state === "active"));
        return () => subscription.remove();
    });
}

export default function RootLayout() {
    const [client] = useState(
        () =>
            new QueryClient({
                defaultOptions: {
                    queries: {
                        staleTime: 30_000,
                        // Yalnızca ulaşılamayan ya da hata veren sunucu bir kez daha denenir; 4xx kesin yanıttır.
                        retry: (count, error) => count < 1 && error instanceof ApiError && (error.status === 0 || error.status >= 500),
                    },
                },
            }),
    );
    const [fontsLoaded, fontError] = useFonts({ PublicSans_400Regular, PublicSans_600SemiBold, SourceSerif4_600SemiBold });

    // Yazı tipi yüklenemezse uygulama telefonun yazı tipiyle açılır.
    if (!fontsLoaded && !fontError) return null;
    return (
        <QueryClientProvider client={client}>
            <AuthProvider>
                <PreferencesProvider>
                    <LockProvider>
                        <Screens />
                    </LockProvider>
                </PreferencesProvider>
            </AuthProvider>
        </QueryClientProvider>
    );
}

function Screens() {
    const { user, loading: signingIn, failed, retry } = useAuth();
    const lock = useLock();
    // Kilit ayarı okunmadan hiçbir sayfa çizilmez: tutarlar bir an bile görünmesin.
    const loading = signingIn || lock.enabled === undefined;
    const colors = useColors();

    useEffect(() => {
        if (!loading) void SplashScreen.hideAsync();
    }, [loading]);

    if (loading) return null;
    if (failed) {
        return (
            <View style={{ flex: 1, justifyContent: "center", padding: 20, backgroundColor: colors.paper }}>
                <LoadFailed onRetry={retry} />
            </View>
        );
    }
    return (
        <>
            {/* Giriş ekranının üstü ve koyu tema koyudur. */}
            <StatusBar style={user ? "auto" : "light"} />
            <Stack screenOptions={{ headerShown: false, contentStyle: { backgroundColor: colors.paper } }}>
                <Stack.Protected guard={user !== null}>
                    <Stack.Screen name="(uygulama)" />
                </Stack.Protected>
                <Stack.Protected guard={user === null}>
                    <Stack.Screen name="giris" />
                    <Stack.Screen name="uye-ol" />
                    <Stack.Screen name="sifremi-unuttum" />
                </Stack.Protected>
            </Stack>
            {user !== null && <LockCover key={user.id} />}
        </>
    );
}
