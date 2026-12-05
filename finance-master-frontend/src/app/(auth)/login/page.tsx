"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import toast from "react-hot-toast";
import { useLocale, useTranslations } from "next-intl";
import { useAuth } from "@/context/AuthContext";
import { errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useDemoStatus } from "@/hooks/useDemoStatus";

const Login = () => {
    const { login, startDemo, user } = useAuth();
    const router = useRouter();
    const t = useTranslations("auth");
    const td = useTranslations("demo.start");
    const locale = useLocale() === "en" ? "en" : "tr";
    const demo = useDemoStatus();
    const [startingDemo, setStartingDemo] = useState(false);
    const [email, setEmail] = useState("");
    const [password, setPassword] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useEffect(() => {
        if (user) router.replace("/");
    }, [user, router]);

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSubmitting(true);
        setError(null);
        try {
            await login(email, password);
            toast.success(t("login.success"));
            router.push("/");
        } catch (err) {
            setError(errorMessage(err, t("login.failed")));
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
                <Button type="submit" disabled={submitting} className="w-full py-2.5">
                    {submitting ? t("login.submitting") : t("login.submit")}
                </Button>
                <p className="pt-2 text-sm text-ink-2">
                    {t.rich("login.noAccount", {
                        link: (c) => <Link href="/register" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{c}</Link>,
                    })}
                </p>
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
