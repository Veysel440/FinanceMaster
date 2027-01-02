import { router, type Href } from "expo-router";
import { Pressable, View } from "react-native";
import { useTranslations } from "use-intl";
import { useAuth } from "@/auth/AuthContext";
import { useColors } from "@/theme";
import { Sheet, Text } from "@/ui";
import { Banknote, Bell, CalendarDays, CalendarRange, Car, ChartCandlestick, ChartColumn, ChartLine, ChevronRight, Coins, CreditCard, FileUp, Flame, FolderOpen, Gem, GitBranch, HandCoins, HeartPulse, House, Landmark, LifeBuoy, Lightbulb, MessageSquareText, PiggyBank, ReceiptText, Repeat, Scale, Settings, ShieldCheck, Tags, Target, UsersRound, Vault, Wallet } from "@/ui/icons";
import { Page } from "@/ui/Page";

const SECTIONS = [
    { href: "/butceler", title: "common.nav.budgets", Icon: Target },
    { href: "/hedefler", title: "common.nav.goals", Icon: PiggyBank },
    { href: "/harcama-plani", title: "plan.title", Icon: Wallet },
    { href: "/duzenli", title: "common.nav.recurring", Icon: Repeat },
    { href: "/maas", title: "salary.title", Icon: Banknote },
    { href: "/abonelikler", title: "subscriptions.title", Icon: ReceiptText },
    { href: "/kiralar", title: "rent.title", Icon: House },
    { href: "/kira-beyani", title: "rentTax.title", Icon: Landmark },
    { href: "/garantiler", title: "warranty.title", Icon: ShieldCheck },
    { href: "/araclar", title: "vehicle.title", Icon: Car },
    { href: "/takvim", title: "common.nav.calendar", Icon: CalendarDays },
    { href: "/nakit-akisi", title: "common.nav.cashflow", Icon: ChartLine },
    { href: "/acil-fon", title: "fund.title", Icon: LifeBuoy },
    { href: "/kartlar", title: "common.nav.cards", Icon: CreditCard },
    { href: "/borclar", title: "debts.title", Icon: HandCoins },
    { href: "/gunler", title: "circle.title", Icon: UsersRound },
    { href: "/net-varlik", title: "networth.title", Icon: Scale },
    { href: "/vadeli-hesaplar", title: "deposit.title", Icon: Vault },
    { href: "/portfoy", title: "portfolio.title", Icon: Gem },
    { href: "/hisseler", title: "stocks.title", Icon: ChartCandlestick },
    { href: "/kurlar", title: "rates.title", Icon: Coins },
    { href: "/projeler", title: "projects.title", Icon: FolderOpen },
    { href: "/senaryolar", title: "scenarios.title", Icon: GitBranch },
    { href: "/saglik", title: "health.title", Icon: HeartPulse },
    { href: "/icgoruler", title: "insights.title", Icon: Lightbulb },
    { href: "/enflasyon", title: "common.nav.inflation", Icon: Flame },
    { href: "/raporlar", title: "common.nav.reports", Icon: ChartColumn },
    { href: "/yil-ozeti", title: "yearReview", Icon: CalendarRange },
] as const;

const INPUTS = [
    { href: "/sms", title: "common.nav.sms", Icon: MessageSquareText },
    { href: "/ice-aktar", title: "common.nav.import", Icon: FileUp },
    { href: "/kategoriler", title: "categories.header.title", Icon: Tags },
] as const;

/** Alt çubuğa sığmayan bölümler. */
export default function Menu() {
    const t = useTranslations();
    const { user } = useAuth();
    return (
        <Page title={t("common.nav.menu")}>
            <Sheet>
                {SECTIONS.filter((s) => s.href !== "/hisseler" || user?.stocks_enabled).map(({ href, title, Icon }) => <MenuRow key={href} href={href} label={t(title)} Icon={Icon} />)}
            </Sheet>
            <Sheet>
                {INPUTS.map(({ href, title, Icon }) => <MenuRow key={href} href={href} label={t(title)} Icon={Icon} />)}
            </Sheet>
            <Sheet>
                <MenuRow href="/bildirimler" label={t("common.nav.notifications")} Icon={Bell} />
                <MenuRow href="/ayarlar" label={t("common.nav.settings")} detail={user?.email} Icon={Settings} />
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
