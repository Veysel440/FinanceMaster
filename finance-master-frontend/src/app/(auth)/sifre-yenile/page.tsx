"use client";

import React, { Suspense, useEffect, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useTranslations } from "next-intl";
import api, { authClient, errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";

/**
 * E-postadaki sıfırlama bağlantısının açıldığı sayfa. Belirteç ve adres ilk
 * çizimde bir kez okunur, hemen adres çubuğundan silinir (geçmişte ve ekran
 * paylaşımında görünmesin); sunucuya yalnızca istek gövdesinde gider.
 * Başarıdan sonra oturum açılmaz: kullanıcı yeni şifresiyle giriş yapar.
 */
function Reset() {
    const t = useTranslations("auth.reset");
    const tf = useTranslations("auth.fields");
    const params = useSearchParams();
    const [token] = useState(() => params.get("token"));
    const [email] = useState(() => params.get("email") ?? "");
    const [password, setPassword] = useState("");
    const [confirmation, setConfirmation] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [done, setDone] = useState(false);
    const [error, setError] = useState<string | null>(token ? null : t("missing"));

    useEffect(() => {
        window.history.replaceState(null, "", window.location.pathname);
    }, []);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (!token) return;
        if (password !== confirmation) {
            setError(t("mismatch"));
            return;
        }
        setSubmitting(true);
        setError(null);
        try {
            await authClient.get("/sanctum/csrf-cookie");
            await api.post("/reset-password", { token, email, password, password_confirmation: confirmation });
            setDone(true);
            setPassword("");
            setConfirmation("");
        } catch (err) {
            setError(errorMessage(err, t("failed")));
        } finally {
            setSubmitting(false);
        }
    };

    if (done) {
        return (
            <AuthLayout title={t("title")}>
                <p role="status" className="rounded-[3px] border border-income/40 p-3 text-sm text-ink">{t("success")}</p>
                <p className="pt-4 text-sm">
                    <Link href="/login" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{t("toLogin")}</Link>
                </p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t("title")}>
            <form onSubmit={handleSubmit} className="space-y-4">
                {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                {token ? (
                    <>
                        {/* Parola yöneticileri yeni şifreyi doğru hesaba kaydetsin diye adres gizli alan olarak durur. */}
                        <input type="email" name="email" autoComplete="username" value={email} readOnly hidden />
                        <p className="text-sm text-ink-2">{email ? t("introFor", { email }) : t("intro")}</p>
                        <label className={labelClass}>
                            {t("new")} <span className="font-normal text-ink-3">{tf("passwordHint")}</span>
                            <input type="password" autoComplete="new-password" minLength={8} maxLength={255} value={password} onChange={(e) => setPassword(e.target.value)} required autoFocus className={fieldClass} />
                        </label>
                        <label className={labelClass}>
                            {t("confirm")}
                            <input type="password" autoComplete="new-password" maxLength={255} value={confirmation} onChange={(e) => setConfirmation(e.target.value)} required className={fieldClass} />
                        </label>
                        <p className="text-xs text-ink-3">{t("note")}</p>
                        <Button type="submit" disabled={submitting} className="w-full py-2.5">
                            {submitting ? t("submitting") : t("submit")}
                        </Button>
                    </>
                ) : null}
                <p className="pt-2 text-sm">
                    <Link href={token ? "/login" : "/sifremi-unuttum"} className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">
                        {token ? t("toLogin") : t("requestNew")}
                    </Link>
                </p>
            </form>
        </AuthLayout>
    );
}

export default function ResetPasswordPage() {
    return (
        <Suspense>
            <Reset />
        </Suspense>
    );
}
