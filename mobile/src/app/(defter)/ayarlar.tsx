import { useQueryClient } from "@tanstack/react-query";
import Constants from "expo-constants";
import { useState } from "react";
import { Linking, Switch, View } from "react-native";
import { useTranslations } from "use-intl";
import { request, SERVER_URL } from "@/api/client";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import type { Locale } from "@/i18n/messages";
import { usePreferences } from "@/i18n/Preferences";
import { useColors } from "@/theme";
import { Button, LinkButton, Notice, Segments, Sheet, Text, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { Page } from "@/ui/Page";

export default function Settings() {
    const t = useTranslations("common");
    const tMobile = useTranslations("mobile");
    const tPrivacy = useTranslations("privacy");
    const colors = useColors();
    const client = useQueryClient();
    const { user, logout } = useAuth();
    const { locale, hidden, setHidden } = usePreferences();
    const errorText = useErrorText();
    const [error, setError] = useState<string | null>(null);
    const [leaving, setLeaving] = useState(false);
    if (user === null) return null;

    const changeLocale = async (next: Locale) => {
        if (next === locale) return;
        setError(null);
        try {
            await request("PUT", "/settings", { body: { currency: user.currency, locale: next } });
            // Kategori adları da dile göre gelir: bütün veriler tazelenir.
            client.setQueryData(ME_KEY, { ...user, locale: next });
            await client.invalidateQueries();
        } catch (e) {
            setError(errorText(e, tMobile("more.languageFailed")));
        }
    };

    const leave = async () => {
        const message = user.is_demo ? tMobile("more.logoutDemo") : tMobile("more.logoutConfirm");
        if (!(await confirm(message, { yes: t("nav.logout"), no: t("nav.close") }))) return;
        setLeaving(true);
        await logout();
    };

    return (
        <Page title={tMobile("tabs.more")}>
            <View style={{ gap: 2 }}>
                <Text size="title" font="serif">{user.name}</Text>
                <Text tone="ink2">{user.email}</Text>
            </View>
            {error !== null && <Notice>{error}</Notice>}
            <View style={{ gap: 8 }}>
                <Text size="small" tone="ink2" font="strong">{t("language.label")}</Text>
                <Segments<Locale> label={t("language.label")} value={locale} onChange={(next) => void changeLocale(next)} options={[{ value: "tr", label: t("language.tr") }, { value: "en", label: t("language.en") }]} />
            </View>
            <Sheet>
                <View style={{ flexDirection: "row", alignItems: "center", justifyContent: "space-between", gap: 16, padding: 16 }}>
                    <View style={{ flex: 1, gap: 2 }}>
                        <Text>{t("privacy.label")}</Text>
                        <Text size="small" tone="ink3">{tMobile("more.privacyHint")}</Text>
                    </View>
                    <Switch accessibilityLabel={t("privacy.label")} value={hidden} onValueChange={setHidden} trackColor={{ true: colors.accent, false: colors.ruleStrong }} thumbColor={colors.sheet} />
                </View>
            </Sheet>
            <Button variant="quiet" label={t("nav.logout")} busy={leaving} onPress={() => void leave()} />
            <LinkButton label={tPrivacy("title")} onPress={() => void Linking.openURL(`${SERVER_URL}/gizlilik`)} />
            <Text size="small" tone="ink3">{tMobile("more.version", { version: Constants.expoConfig?.version ?? "" })}</Text>
        </Page>
    );
}
