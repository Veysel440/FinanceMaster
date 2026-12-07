"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import toast from "react-hot-toast";
import { useLocale, useTranslations } from "next-intl";
import type { AxiosError } from "axios";
import { useAuth, type TwoFactorPending } from "@/context/AuthContext";
import { errorMessage, type ApiError } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useDemoStatus } from "@/hooks/useDemoStatus";
import { useRegistrationStatus } from "@/hooks/useRegistrationStatus";

const Login = () => {
    const { login, completeTwoFactor, startDemo, user } = useAuth();
    const router = useRouter();
    const t = useTranslations("auth");
    const td = useTranslations("demo.start");
    const locale = useLocale() === "en" ? "en" : "tr";
    const demo = useDemoStatus();
    const registration = useRegistrationStatus();
    const [startingDemo, setStartingDemo] = useState(false);
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);
    // İkinci adım: şifre doğrulandı, doğrulayıcı kodu bekleniyor.
    const [pending, setPending] = useState<TwoFactorPending | null>(null);
    const [useRecovery, setUseRecovery] = useState(false);
    const [code, setCode] = useState("");

    useEffect(() => {
        if (user) router.replace("/");
    }, [user, router]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        setError(null);
        try {
            const twoFactor = await login(email, password);
            if (twoFactor) {
                setPending(twoFactor);
                setPassword("");
                return;
            }
            toast.success(t("login.success"));
            router.push("/");
        } catch (err) {
            setError(errorMessage(err, t("login.failed")));
        } finally {
            setSubmitting(false);
        }
    };

    const backToPassword = (message: string | null) => {
        setPending(null);
        setCode("");
        setUseRecovery(false);
        setError(message);
    };

    const handleTwoFactor = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!pending) return;
        setSubmitting(true);
        setError(null);
        try {
            await completeTwoFactor(pending.challenge, useRecovery ? { recovery_code: code } : { code });
            toast.success(t("login.success"));
            router.push("/");
        } catch (err) {
            // "challenge" hatası: belirtecin süresi doldu ya da deneme hakkı bitti; şifre adımına dönülür.
            const expired = (err as AxiosError<ApiError>).response?.data?.errors?.challenge?.[0];
            if (expired) {
                backToPassword(expired);
            } else {
                setError(errorMessage(err, t("twoFactor.failed")));
                setCode("");
            }
        } finally {
            setSubmitting(false);
        }
    };

    const handleDemo = async () => {
        setStartingDemo(true);
        setError(null);
        try {
            await startDemo(locale);
            toast.success(td("ready"));
            router.push("/");
        } catch (err) {
            setError(errorMessage(err, td("failed")));
        } finally {
            setStartingDemo(false);
        }
    };

    if (pending) {
        return (
            <AuthLayout title={t("twoFactor.title")}>
                <form onSubmit={handleTwoFactor} className="space-y-4">
                    {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                    <p className="text-sm text-ink-2">{useRecovery ? t("twoFactor.recoveryIntro") : t("twoFactor.intro")}</p>
                    <label className={labelClass}>
                        {useRecovery ? t("twoFactor.recoveryLabel") : t("twoFactor.codeLabel")}
                        {useRecovery ? (
                            <input
                                key="recovery"
                                autoComplete="off"
                                autoCapitalize="none"
                                spellCheck={false}
                                value={code}
                                onChange={(e) => setCode(e.target.value)}
                                required
                                maxLength={32}
                                autoFocus
                                className={`${fieldClass} font-mono tracking-wider`}
                            />
                        ) : (
                            <input
                                key="totp"
                                inputMode="numeric"
                                autoComplete="one-time-code"
                                pattern="[0-9 ]{6,7}"
                                value={code}
                                onChange={(e) => setCode(e.target.value.replace(/[^0-9 ]/g, ""))}
                                required
                                maxLength={7}
                                autoFocus
                                className={`${fieldClass} font-mono text-lg tracking-[0.3em]`}
                            />
                        )}
                    </label>
                    <Button type="submit" disabled={submitting} className="w-full py-2.5">
                        {submitting ? t("twoFactor.verifying") : t("twoFactor.submit")}
                    </Button>
                    <div className="flex flex-wrap justify-between gap-2 pt-2 text-sm">
                        <Button type="button" variant="link" onClick={() => { setUseRecovery((v) => !v); setCode(""); setError(null); }}>
                            {useRecovery ? t("twoFactor.useApp") : t("twoFactor.useRecovery")}
                        </Button>
                        <Button type="button" variant="link" onClick={() => backToPassword(null)}>
                            {t("twoFactor.back")}
                        </Button>
                    </div>
                </form>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t("login.title")}>
            <form onSubmit={handleSubmit} className="space-y-4">
                {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                <label className={labelClass}>
                    {t("fields.email")}
                    <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required className={fieldClass} />
                </label>
                <label className={labelClass}>
                    {t("fields.password")}
                    <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required className={fieldClass} />
                </label>
                <p className="-mt-2 text-right text-sm">
                    <Link href="/sifremi-unuttum" className="text-ink-2 underline underline-offset-2 hover:text-accent">{t("login.forgot")}</Link>
                </p>
                <Button type="submit" disabled={submitting} className="w-full py-2.5">
                    {submitting ? t("login.submitting") : t("login.submit")}
                </Button>
                {registration.data?.enabled !== false && (
                    <p className="pt-2 text-sm text-ink-2">
                        {t.rich("login.noAccount", {
                            link: (c) => <Link href="/register" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{c}</Link>,
                        })}
                    </p>
                )}
            </form>
            {demo.data?.enabled && (
                <div className="mt-6 border-t border-rule pt-5">
                    <Button type="button" variant="quiet" onClick={handleDemo} disabled={startingDemo || submitting} className="w-full py-2.5">
                        {startingDemo ? td("starting") : td("button")}
                    </Button>
                    <p className="mt-2 text-xs text-ink-3">{td("hint", { hours: demo.data.ttl_hours })}</p>
                </div>
            )}
        </AuthLayout>
    );
};

export default Login;
