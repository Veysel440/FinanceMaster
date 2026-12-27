import { router } from "expo-router";
import React from "react";
import { KeyboardAvoidingView, Platform, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { useColors } from "@/theme";
import { X } from "@/ui/icons";
import { IconButton, Text } from "./index";

/** Alttan açılan form: başlık, kapat düğmesi ve klavyenin örtmediği içerik. */
export function FormScreen({ title, children }: { title: string; children: React.ReactNode }) {
    const t = useTranslations("common.nav");
    const colors = useColors();
    const insets = useSafeAreaInsets();
    return (
        <KeyboardAvoidingView behavior={Platform.OS === "ios" ? "padding" : "height"} style={{ flex: 1, backgroundColor: colors.paper }}>
            <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", paddingTop: Platform.OS === "ios" ? 8 : insets.top + 4, paddingLeft: 20, paddingRight: 6, borderBottomWidth: 1, borderColor: colors.ink }}>
                <Text size="title" font="serif" accessibilityRole="header" numberOfLines={1} style={{ flexShrink: 1 }}>{title}</Text>
                <IconButton label={t("close")} onPress={() => (router.canGoBack() ? router.back() : router.replace("/"))}><X size={22} color={colors.ink} /></IconButton>
            </View>
            <ScrollView keyboardShouldPersistTaps="handled" contentContainerStyle={{ padding: 20, paddingBottom: insets.bottom + 24, gap: 18, width: "100%", maxWidth: 520, alignSelf: "center" }}>
                {children}
            </ScrollView>
        </KeyboardAvoidingView>
    );
}
