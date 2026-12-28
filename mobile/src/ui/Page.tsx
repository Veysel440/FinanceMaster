import { router } from "expo-router";
import React, { useState } from "react";
import { RefreshControl, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { useColors } from "@/theme";
import { ArrowLeft } from "@/ui/icons";
import { IconButton, Text } from "./index";

/** Sayfa altında yeni kayıt düğmesinin örtmediği boşluk. */
export const PAGE_BOTTOM = 96;

export function PageTitle({ title, back = false, action }: { title: string; back?: boolean; action?: React.ReactNode }) {
    const colors = useColors();
    const t = useTranslations("mobile.nav");
    return (
        <View style={{ flexDirection: "row", alignItems: back ? "center" : "flex-end", justifyContent: "space-between", borderBottomWidth: 1, borderColor: colors.ink, paddingBottom: 6 }}>
            {back && (
                <View style={{ marginLeft: -14 }}>
                    <IconButton label={t("back")} onPress={() => (router.canGoBack() ? router.back() : router.replace("/menu"))}><ArrowLeft size={24} color={colors.ink} /></IconButton>
                </View>
            )}
            <Text size={back ? "heading" : "page"} font="serif" accessibilityRole="header" style={{ flexShrink: 1, flexGrow: 1 }}>{title}</Text>
            {action}
        </View>
    );
}

type PageProps = {
    title: string;
    /** Sekme değil, menüden açılan sayfa: geri düğmesi olur, yeni kayıt düğmesi olmaz. */
    back?: boolean;
    action?: React.ReactNode;
    onRefresh?: () => Promise<unknown>;
    children: React.ReactNode;
};

/** Çekince yenilenen, kenar boşluklu sayfa. Kaydırılan alan durum çubuğunun altında başlar: yazılar saatin altına girmez. */
export function Page({ title, back = false, action, onRefresh, children }: PageProps) {
    const insets = useSafeAreaInsets();
    const refresh = useRefresh(onRefresh);
    return (
        <ScrollView
            refreshControl={refresh}
            style={{ marginTop: insets.top }}
            contentContainerStyle={{ paddingTop: back ? 4 : 16, paddingBottom: back ? insets.bottom + 32 : PAGE_BOTTOM, paddingHorizontal: 20, gap: 20, width: "100%", maxWidth: 720, alignSelf: "center" }}
        >
            <PageTitle title={title} back={back} action={action} />
            {children}
        </ScrollView>
    );
}

export function useRefresh(onRefresh?: () => Promise<unknown>) {
    const [refreshing, setRefreshing] = useState(false);
    const colors = useColors();
    if (!onRefresh) return undefined;
    return (
        <RefreshControl
            refreshing={refreshing}
            tintColor={colors.accent}
            colors={[colors.accent]}
            onRefresh={() => {
                setRefreshing(true);
                void onRefresh().finally(() => setRefreshing(false));
            }}
        />
    );
}
