"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useTranslations } from "next-intl";
import api, { authClient, errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";

/**
 * Şifre sıfırlama bağlantısı ister. Sunucu, adres kayıtlı olsun olmasın aynı
 * yanıtı verir; sayfa da hep aynı mesajı gösterir.
 */
export default function ForgotPasswordPage() {
    const t = useTranslations("auth.forgot");
    const tf = useTranslations("auth.fields");
    const [email, setEmail] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [sent, setSent] = useState(false);
    const [error, setError] = useState<string | null>(null);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        setError(null);
        try {
            await authClient.get("/sanctum/csrf-cookie");
            await api.post("/forgot-password", { email });
            setSent(true);
        } catch (err) {
            setError(errorMessage(err, t("failed")));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <AuthLayout title={t("title")}>
            {sent ? (
                <div className="space-y-4">
                    <p role="status" className="rounded-[3px] border border-income/40 p-3 text-sm text-ink">{t("sent", { email })}</p>
                    <p className="text-sm text-ink-2">{t("sentHint")}</p>
                </div>
            ) : (
                <form onSubmit={handleSubmit} className="space-y-4">
                    {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                    <p className="text-sm text-ink-2">{t("intro")}</p>
                    <label className={labelClass}>
                        {tf("email")}
                        <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required maxLength={255} autoFocus className={fieldClass} />
                    </label>
                    <Button type="submit" disabled={submitting} className="w-full py-2.5">
                        {submitting ? t("submitting") : t("submit")}
                    </Button>
                </form>
            )}
            <p className="pt-4 text-sm">
                <Link href="/login" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{t("toLogin")}</Link>
            </p>
        </AuthLayout>
    );
}
