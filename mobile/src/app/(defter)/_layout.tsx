import { router } from "expo-router";
import { Tabs } from "expo-router/js-tabs";
import { BookOpen, Landmark, Plus, ReceiptText, Settings } from "@/ui/icons";
import { Pressable, View } from "react-native";
import { useSafeAreaInsets } from "react-native-safe-area-context";
import { useTranslations } from "use-intl";
import { FONTS, useColors } from "@/theme";

const BAR_HEIGHT = 58;

export default function LedgerTabs() {
    const colors = useColors();
    const insets = useSafeAreaInsets();
    const t = useTranslations();
    const icon = (Icon: typeof Plus) =>
        function TabIcon({ focused }: { focused: boolean }) {
            return <Icon size={22} color={focused ? colors.accent : colors.ink3} />;
        };

    return (
        <View style={{ flex: 1, backgroundColor: colors.paper }}>
            <Tabs
                screenOptions={{
                    headerShown: false,
                    sceneStyle: { backgroundColor: colors.paper },
                    tabBarActiveTintColor: colors.accent,
                    tabBarInactiveTintColor: colors.ink3,
                    tabBarLabelStyle: { fontFamily: FONTS.strong, fontSize: 12 },
                    tabBarStyle: { height: BAR_HEIGHT + insets.bottom, paddingBottom: insets.bottom, paddingTop: 4, backgroundColor: colors.sheet, borderTopColor: colors.rule },
                }}
            >
                <Tabs.Screen name="index" options={{ title: t("common.nav.overviewShort"), tabBarIcon: icon(BookOpen) }} />
                <Tabs.Screen name="islemler" options={{ title: t("common.nav.transactions"), tabBarIcon: icon(ReceiptText) }} />
                <Tabs.Screen name="hesaplar" options={{ title: t("mobile.tabs.accounts"), tabBarIcon: icon(Landmark) }} />
                <Tabs.Screen name="ayarlar" options={{ title: t("mobile.tabs.more"), tabBarIcon: icon(Settings) }} />
            </Tabs>
            {/* Kayıt girmek her sekmeden tek dokunuş. */}
            <Pressable
                accessibilityRole="button"
                accessibilityLabel={t("common.nav.newEntry")}
                onPress={() => router.push("/kayit")}
                style={({ pressed }) => ({
                    position: "absolute",
                    right: 20,
                    bottom: BAR_HEIGHT + insets.bottom + 16,
                    width: 56,
                    height: 56,
                    borderRadius: 28,
                    alignItems: "center",
                    justifyContent: "center",
                    backgroundColor: pressed ? colors.accentHover : colors.accent,
                    boxShadow: "0 3px 10px rgba(0,0,0,0.25)",
                })}
            >
                <Plus size={26} color={colors.accentInk} />
            </Pressable>
        </View>
    );
}
