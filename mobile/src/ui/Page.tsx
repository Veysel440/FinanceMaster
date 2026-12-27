import React, { useState } from "react";
import { RefreshControl, ScrollView, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useColors } from "@/theme";
import { Text } from "./index";

/** Sayfa altında yeni kayıt düğmesinin örtmediği boşluk. */
export const PAGE_BOTTOM = 96;

export function PageTitle({ title, action }: { title: string; action?: React.ReactNode }) {
    const colors = useColors();
    return (
        <View style={{ flexDirection: "row", alignItems: "flex-end", justifyContent: "space-between", borderBottomWidth: 1, borderColor: colors.ink, paddingBottom: 6 }}>
            <Text size="page" font="serif" accessibilityRole="header" style={{ flexShrink: 1 }}>{title}</Text>
            {action}
        </View>
    );
}

/** Çekince yenilenen, kenar boşluklu sekme sayfası. */
export function Page({ title, action, onRefresh, children }: { title: string; action?: React.ReactNode; onRefresh?: () => Promise<unknown>; children: React.ReactNode }) {
    const insets = useSafeAreaInsets();
    const refresh = useRefresh(onRefresh);
    return (
        <ScrollView
            refreshControl={refresh}
            contentContainerStyle={{ paddingTop: insets.top + 16, paddingBottom: PAGE_BOTTOM, paddingHorizontal: 20, gap: 20, width: "100%", maxWidth: 720, alignSelf: "center" }}
        >
            <PageTitle title={title} action={action} />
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
