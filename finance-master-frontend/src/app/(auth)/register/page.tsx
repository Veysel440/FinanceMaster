"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import toast from "react-hot-toast";
import { useTranslations } from "next-intl";
import { useAuth } from "@/context/AuthContext";
import { errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useRegistrationStatus } from "@/hooks/useRegistrationStatus";

const Register = () => {
    const { register, user } = useAuth();
    const router = useRouter();
    const t = useTranslations("auth");
    const tp = useTranslations("privacy");
    const registration = useRegistrationStatus();
    const [form, setForm] = useState({ name: "", email: "", password: "", password_confirmation: "" });
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (user) router.replace("/");
    }, [user, router]);

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        if (form.password !== form.password_confirmation) {
            setError(t("register.passwordMismatch"));
            return;
        }
        setSubmitting(true);
        setError(null);
        try {
            await register(form);
            toast.success(t("register.success"));
            // Yeni kullanıcı kurulum adımlarıyla karşılanır.
            router.push("/welcome");
        } catch (err) {
            setError(errorMessage(err, t("register.failed")));
        } finally {
            setSubmitting(false);
        }
    };

    // Tanıtım sunucusu: yeni hesap yok, ziyaretçi demoya yönlendirilir.
    if (registration.data?.enabled === false) {
        return (
            <AuthLayout title={t("register.title")}>
                <p role="status" className="leading-relaxed text-ink-2">{t("register.closed")}</p>
                <p className="mt-6">
                    <Link href="/login" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">
                        {t("register.closedCta")}
                    </Link>
                </p>
            </AuthLayout>
        );
    }

    return (
        <AuthLayout title={t("register.title")}>
            <form onSubmit={handleSubmit} className="space-y-4">
                {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                <label className={labelClass}>
                    {t("fields.name")}
                    <input name="name" autoComplete="name" value={form.name} onChange={change} required className={fieldClass} />
                </label>
                <label className={labelClass}>
                    {t("fields.email")}
                    <input name="email" type="email" autoComplete="email" value={form.email} onChange={change} required className={fieldClass} />
                </label>
                <label className={labelClass}>
                    {t("fields.password")} <span className="font-normal text-ink-3">{t("fields.passwordHint")}</span>
                    <input name="password" type="password" autoComplete="new-password" minLength={8} value={form.password} onChange={change} required className={fieldClass} />
                </label>
                <label className={labelClass}>
                    {t("fields.passwordConfirm")}
                    <input name="password_confirmation" type="password" autoComplete="new-password" value={form.password_confirmation} onChange={change} required className={fieldClass} />
                </label>
                <p className="text-xs leading-relaxed text-ink-3">
                    {tp.rich("registerNote", {
                        link: (c) => <Link href="/gizlilik" className="underline underline-offset-2 hover:text-ink">{c}</Link>,
                    })}
                </p>
                <Button type="submit" disabled={submitting} className="w-full py-2.5">
                    {submitting ? t("register.submitting") : t("register.submit")}
                </Button>
                <p className="pt-2 text-sm text-ink-2">
                    {t.rich("register.haveAccount", {
                        link: (c) => <Link href="/login" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{c}</Link>,
                    })}
                </p>
            </form>
        </AuthLayout>
    );
};

export default Register;
