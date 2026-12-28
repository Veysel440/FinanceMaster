import { useQuery } from "@tanstack/react-query";
import { router } from "expo-router";
import { useState } from "react";
import { View } from "react-native";
import { useTranslations } from "use-intl";
import { ApiError, getData } from "@/api/client";
import type { DemoStatus, RegistrationStatus } from "@/api/types";
import { useAuth } from "@/auth/AuthContext";
import { usePreferences } from "@/i18n/Preferences";
import { Button, Field, LinkButton, Text, useErrorText } from "@/ui";
import { AuthPage } from "@/ui/AuthPage";

export default function Login() {
    const t = useTranslations("auth");
    const tDemo = useTranslations("demo.start");
    const { locale } = usePreferences();
    const { login, completeTwoFactor, startDemo } = useAuth();
    const errorText = useErrorText();

    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    // Şifre doğrulandı, doğrulayıcı kodu bekleniyor. Belirteç yalnızca bellektedir.
    const [challenge, setChallenge] = useState<string | null>(null);
    const [recovery, setRecovery] = useState(false);
    const [code, setCode] = useState("");
    const [busy, setBusy] = useState<"login" | "demo" | null>(null);
    const [error, setError] = useState<string | null>(null);

    const demo = useQuery({ queryKey: ["demo-status"], queryFn: ({ signal }) => getData<DemoStatus>("/demo", undefined, signal), staleTime: 10 * 60_000 });
    const registration = useQuery({ queryKey: ["registration-status"], queryFn: ({ signal }) => getData<RegistrationStatus>("/registration", undefined, signal), staleTime: 10 * 60_000 });

    const run = async (kind: "login" | "demo", action: () => Promise<void>, failed: (e: unknown) => void) => {
        setBusy(kind);
        setError(null);
        try {
            await action();
        } catch (e) {
            failed(e);
        } finally {
            setBusy(null);
        }
    };

    const submitPassword = () =>
        run("login", async () => {
            const next = await login(email.trim(), password, locale);
            if (next !== null) {
                setChallenge(next);
                setPassword("");
            }
        }, (e) => setError(errorText(e, t("login.failed"))));

    const backToPassword = (message: string | null) => {
        setChallenge(null);
        setCode("");
        setRecovery(false);
        setError(message);
    };

    const submitCode = (belirtec: string) =>
        run("login", () => completeTwoFactor(belirtec, recovery ? { recovery_code: code.trim() } : { code: code.trim() }, locale), (e) => {
            // Belirtecin süresi doldu ya da deneme hakkı bitti: şifre adımına dönülür.
            const expired = e instanceof ApiError ? e.errors.challenge?.[0] : undefined;
            if (expired) return backToPassword(expired);
            setError(errorText(e, t("twoFactor.failed")));
            setCode("");
        });

    const submitDemo = () => run("demo", () => startDemo(locale), (e) => setError(errorText(e, tDemo("failed"))));

    if (challenge !== null) {
        return (
            <AuthPage title={t("twoFactor.title")} error={error}>
                <Text tone="ink2">{recovery ? t("twoFactor.recoveryIntro") : t("twoFactor.intro")}</Text>
                <Field
                    key={recovery ? "recovery" : "code"}
                    label={recovery ? t("twoFactor.recoveryLabel") : t("twoFactor.codeLabel")}
                    value={code}
                    onChangeText={setCode}
                    autoFocus
                    autoCapitalize="none"
                    autoCorrect={false}
                    autoComplete={recovery ? "off" : "one-time-code"}
                    textContentType={recovery ? "none" : "oneTimeCode"}
                    keyboardType={recovery ? "default" : "number-pad"}
                    maxLength={recovery ? 32 : 6}
                    onSubmitEditing={() => submitCode(challenge)}
                />
                <Button label={busy ? t("twoFactor.verifying") : t("twoFactor.submit")} busy={busy !== null} disabled={code.trim() === ""} onPress={() => submitCode(challenge)} />
                <LinkButton
                    label={recovery ? t("twoFactor.useApp") : t("twoFactor.useRecovery")}
                    onPress={() => {
                        setRecovery(!recovery);
                        setCode("");
                        setError(null);
                    }}
                />
                <LinkButton label={t("twoFactor.back")} onPress={() => backToPassword(null)} />
            </AuthPage>
        );
    }

    return (
        <AuthPage title={t("login.title")} error={error}>
            <Field label={t("fields.email")} value={email} onChangeText={setEmail} autoCapitalize="none" autoCorrect={false} autoComplete="email" textContentType="username" keyboardType="email-address" returnKeyType="next" />
            <Field label={t("fields.password")} value={password} onChangeText={setPassword} secureTextEntry autoComplete="current-password" textContentType="password" returnKeyType="go" onSubmitEditing={submitPassword} />
            <Button label={busy === "login" ? t("login.submitting") : t("login.submit")} busy={busy === "login"} disabled={busy !== null || email.trim() === "" || password === ""} onPress={submitPassword} />
            <LinkButton label={t("login.forgot")} onPress={() => router.push("/sifremi-unuttum")} />
            {demo.data?.enabled && (
                <View style={{ gap: 8 }}>
                    <Button variant="quiet" label={busy === "demo" ? tDemo("starting") : tDemo("button")} busy={busy === "demo"} disabled={busy !== null} onPress={submitDemo} />
                    <Text size="small" tone="ink3">{tDemo("hint", { hours: demo.data.ttl_hours })}</Text>
                </View>
            )}
            {registration.data?.enabled && <LinkButton label={t.markup("login.noAccount", { link: (text) => text })} onPress={() => router.push("/uye-ol")} />}
        </AuthPage>
    );
}
