import React from "react";
import { KeyboardAvoidingView, Linking, Platform, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { SERVER_URL } from "@/api/client";
import { usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { LinkButton, Notice, Text } from "./index";

/** Oturum açmadan görülen sayfaların ortak kabı: kapak, başlık, hata ve gizlilik bağlantısı. */
export function AuthPage({ title, error, children }: { title: string; error: string | null; children: React.ReactNode }) {
    const t = useTranslations("auth.layout");
    const tCommon = useTranslations("common");
    const tPrivacy = useTranslations("privacy");
    const { locale } = usePreferences();
    const colors = useColors();
    const insets = useSafeAreaInsets();
    return (
        <KeyboardAvoidingView behavior={Platform.OS === "ios" ? "padding" : "height"} style={{ flex: 1, backgroundColor: colors.paper }}>
            {/* Kapağın rengi durum çubuğunun altında sabit kalır: sayfa kayınca açık renkli saat okunur. */}
            <View style={{ height: insets.top, backgroundColor: colors.cloth }} />
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ paddingBottom: insets.bottom + 24 }}>
                <View style={{ backgroundColor: colors.cloth, paddingTop: 36, paddingBottom: 32, paddingHorizontal: 24, gap: 6 }}>
                    <Text size="page" font="serif" accessibilityRole="header" style={{ color: colors.clothInk }}>{tCommon("brand")}</Text>
                    <Text style={{ color: colors.clothMuted }}>{t("coverSubtitle")}</Text>
                </View>
                <View style={{ padding: 24, gap: 18, width: "100%", maxWidth: 520, alignSelf: "center" }}>
                    <Text size="title" font="serif" accessibilityRole="header">{title}</Text>
                    {error !== null && <Notice>{error}</Notice>}
                    {children}
                    <LinkButton label={tPrivacy("title")} tone="ink3" onPress={() => void Linking.openURL(`${SERVER_URL}/gizlilik?dil=${locale}`)} />
                </View>
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
