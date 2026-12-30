import { useQueryClient } from "@tanstack/react-query";
import Constants from "expo-constants";
import { router } from "expo-router";
import { useState } from "react";
import { Linking, View } from "react-native";
import { useTranslations } from "use-intl";
import { request, SERVER_URL } from "@/api/client";
import { ME_KEY, useAuth } from "@/auth/AuthContext";
import type { Locale } from "@/i18n/messages";
import { usePreferences } from "@/i18n/Preferences";
import { useLock } from "@/lock/Lock";
import { usePush } from "@/push/usePush";
import { Button, LinkButton, LinkRow, Notice, Segments, Sheet, Text, Toggle, useErrorText } from "@/ui";
import { confirm } from "@/ui/confirm";
import { ChevronRight } from "@/ui/icons";
import { Page } from "@/ui/Page";
import { useColors } from "@/theme";

export default function Settings() {
    const t = useTranslations("common");
    const tMobile = useTranslations("mobile");
    const tPrivacy = useTranslations("privacy");
    const tData = useTranslations("dataRights");
    const colors = useColors();
    const lock = useLock();
    const push = usePush();
    const client = useQueryClient();
    const { user, logout } = useAuth();
    const { locale, hidden, setHidden } = usePreferences();
    const errorText = useErrorText();
    const [error, setError] = useState<string | null>(null);
    // Bildirim izni telefonda kapalı: yalnızca telefonun ayarlarından açılabilir.
    const [denied, setDenied] = useState(false);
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

    const changeLock = async (next: boolean) => {
        setError(null);
        if ((await lock.change(next)) === "noScreenLock") setError(tMobile("lock.noScreenLock"));
    };

    const changePush = async (next: boolean) => {
        setError(null);
        setDenied(false);
        try {
            setDenied(!(await push.change(next)));
        } catch (e) {
            setError(errorText(e, tMobile("push.failed")));
        }
    };

    const leave = async () => {
        const message = user.is_demo ? tMobile("more.logoutDemo") : tMobile("more.logoutConfirm");
        if (!(await confirm(message, { yes: t("nav.logout"), no: t("nav.close") }))) return;
        setLeaving(true);
        await logout();
    };

    return (
        <Page back title={tMobile("tabs.more")}>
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
                <View style={{ padding: 16, gap: 20 }}>
                    <Toggle label={t("privacy.label")} hint={tMobile("more.privacyHint")} value={hidden} onChange={setHidden} />
                    <Toggle label={tMobile("lock.label")} hint={tMobile("lock.hint")} value={lock.enabled === true} onChange={(next) => void changeLock(next)} />
                    {push.available && <Toggle label={tMobile("push.label")} hint={tMobile("push.hint")} value={push.enabled} onChange={(next) => void changePush(next)} />}
                    {denied && (
                        <>
                            <Notice>{tMobile("push.denied")}</Notice>
                            <Button variant="quiet" label={tMobile("push.openSettings")} onPress={() => void Linking.openSettings()} />
                        </>
                    )}
                </View>
            </Sheet>
            <Sheet>
                <LinkRow label={tMobile("account.title")} detail={tMobile("account.detail")} onPress={() => router.push("/profil")}><ChevronRight size={18} color={colors.ink3} /></LinkRow>
                <LinkRow label={tMobile("account.preferences")} onPress={() => router.push("/tercihler")}><ChevronRight size={18} color={colors.ink3} /></LinkRow>
                {!user.is_demo && <LinkRow label={tData("title")} detail={tMobile("data.detail")} onPress={() => router.push("/verilerim")}><ChevronRight size={18} color={colors.ink3} /></LinkRow>}
            </Sheet>
            <Button variant="quiet" label={t("nav.logout")} busy={leaving} onPress={() => void leave()} />
            <LinkButton label={tPrivacy("title")} onPress={() => void Linking.openURL(`${SERVER_URL}/gizlilik?dil=${locale}`)} />
            <Text size="small" tone="ink3">{tMobile("more.version", { version: Constants.expoConfig?.version ?? "" })}</Text>
        </Page>
    );
}
