import { router } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { request } from "@/api/client";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Notice, Text, useErrorText } from "@/ui";
import { AuthPage } from "@/ui/AuthPage";

/** Sıfırlama bağlantısı ister. Yeni şifre, e-postadaki bağlantının açtığı web sayfasında belirlenir. */
export default function ForgotPassword() {
    const t = useTranslations("auth");
    const { locale } = usePreferences();
    const errorText = useErrorText();
    const [email, setEmail] = useState("");
    const [sentTo, setSentTo] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = async () => {
        const address = email.trim();
        if (address === "") return;
        setBusy(true);
        setError(null);
        try {
            await request("POST", "/forgot-password", { body: { email: address, locale } });
            setSentTo(address);
        } catch (e) {
            setError(errorText(e, t("forgot.failed")));
        } finally {
            setBusy(false);
        }
    };

    return (
        <AuthPage title={t("forgot.title")} error={error}>
            {sentTo === null ? (
                <>
                    <Text tone="ink2">{t("forgot.intro")}</Text>
                    <Field label={t("fields.email")} value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="username" keyboardType="email-address" returnKeyType="send" onSubmitEditing={() => void submit()} />
                    <Button label={busy ? t("forgot.submitting") : t("forgot.submit")} busy={busy} disabled={email.trim() === ""} onPress={() => void submit()} />
                </>
            ) : (
                <>
                    <Notice tone="accent">{t("forgot.sent", { email: sentTo })}</Notice>
                    <Text tone="ink2">{t("forgot.sentHint")}</Text>
                </>
            )}
            <LinkButton label={t("forgot.toLogin")} onPress={() => router.dismissTo("/giris")} />
        </AuthPage>
    );
}
