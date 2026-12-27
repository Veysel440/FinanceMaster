import { router, type Href } from "expo-router";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { useAuth } from "@/auth/AuthContext";
import { useColors } from "@/theme";
import { Sheet, Text } from "@/ui";
import { CalendarDays, ChartColumn, ChartLine, ChevronRight, CreditCard, PiggyBank, Repeat, Settings, Target } from "@/ui/icons";
import { Page } from "@/ui/Page";

const SECTIONS = [
    { href: "/butceler", name: "budgets", Icon: Target },
    { href: "/hedefler", name: "goals", Icon: PiggyBank },
    { href: "/duzenli", name: "recurring", Icon: Repeat },
    { href: "/takvim", name: "calendar", Icon: CalendarDays },
    { href: "/nakit-akisi", name: "cashflow", Icon: ChartLine },
    { href: "/kartlar", name: "cards", Icon: CreditCard },
    { href: "/raporlar", name: "reports", Icon: ChartColumn },
] as const;

/** Alt çubuğa sığmayan bölümler. */
export default function Menu() {
    const t = useTranslations("common.nav");
    const { user } = useAuth();
    return (
        <Page title={t("menu")}>
            <Sheet>
                {SECTIONS.map(({ href, name, Icon }) => <MenuRow key={href} href={href} label={t(name)} Icon={Icon} />)}
            </Sheet>
            <Sheet>
                <MenuRow href="/ayarlar" label={t("settings")} detail={user?.email} Icon={Settings} />
            </Sheet>
        </Page>
    );
}

function MenuRow({ href, label, detail, Icon }: { href: Href; label: string; detail?: string; Icon: typeof Target }) {
    const colors = useColors();
    return (
        <Pressable
            accessibilityRole="link"
            accessibilityLabel={label}
            onPress={() => router.push(href)}
            style={({ pressed }) => ({ minHeight: 56, paddingHorizontal: 16, flexDirection: "row", alignItems: "center", gap: 14, borderBottomWidth: 1, borderColor: colors.rule, backgroundColor: pressed ? colors.paper2 : "transparent" })}
        >
            <Icon size={21} color={colors.ink2} />
            <View style={{ flex: 1 }}>
                <Text>{label}</Text>
                {detail && <Text size="small" tone="ink3" numberOfLines={1}>{detail}</Text>}
            </View>
            <ChevronRight size={18} color={colors.ink3} />
        </Pressable>
    );
}
