import { router } from "expo-router";
import { useState } from "react";
import { useTranslations } from "use-intl";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Text, useErrorText } from "@/ui";
import { AuthPage } from "@/ui/AuthPage";

/** Yeni hesap; açılınca oturum da açılır ve uygulama özete geçer. */
export default function Register() {
    const t = useTranslations("auth");
    const tPrivacy = useTranslations("privacy");
    const { locale } = usePreferences();
    const { register } = useAuth();
    const errorText = useErrorText();
    const [name, setName] = useState("");
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [again, setAgain] = useState("");
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const submit = async () => {
        if (password !== again) return setError(t("register.passwordMismatch"));
        setBusy(true);
        setError(null);
        try {
            await register({ name: name.trim(), email: email.trim().toLowerCase(), password, password_confirmation: again, locale });
        } catch (e) {
            setError(errorText(e, t("register.failed")));
            setBusy(false);
        }
    };

    return (
        <AuthPage title={t("register.title")} error={error}>
            <Field label={t("fields.name")} value={name} onChangeText={setName} autoComplete="name" textContentType="name" autoCapitalize="words" maxLength={255} returnKeyType="next" />
            <Field label={t("fields.email")} value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="username" keyboardType="email-address" maxLength={255} returnKeyType="next" />
            <Field label={t("fields.password")} hint={t("fields.passwordHint")} value={password} onChangeText={setPassword} secureTextEntry autoComplete="new-password" textContentType="newPassword" returnKeyType="next" />
            <Field label={t("fields.passwordConfirm")} value={again} onChangeText={setAgain} secureTextEntry autoComplete="new-password" textContentType="newPassword" returnKeyType="go" onSubmitEditing={() => void submit()} />
            <Button label={busy ? t("register.submitting") : t("register.submit")} busy={busy} disabled={name.trim() === "" || email.trim() === "" || password === "" || again === ""} onPress={() => void submit()} />
            <Text size="small" tone="ink3">{tPrivacy.markup("registerNote", { link: (text) => text })}</Text>
            <LinkButton label={t.markup("register.haveAccount", { link: (text) => text })} onPress={() => router.dismissTo("/giris")} />
        </AuthPage>
    );
}
