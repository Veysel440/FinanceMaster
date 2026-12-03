"use client";

import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import toast from "react-hot-toast";
import { useAuth } from "@/context/AuthContext";
import { errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { Button, fieldClass, labelClass } from "@/components/ui";

const Login = () => {
    const { login, user } = useAuth();
    const router = useRouter();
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
            toast.success("Giriş başarılı!");
            router.push("/");
        } catch (err) {
            setError(errorMessage(err, "Giriş yapılamadı. Bilgilerini kontrol et."));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <AuthLayout title="Giriş yap">
            <form onSubmit={handleSubmit} className="space-y-4">
                {error && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{error}</p>}
                <label className={labelClass}>
                    E-posta
                    <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required className={fieldClass} />
                </label>
                <label className={labelClass}>
                    Şifre
                    <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required className={fieldClass} />
                </label>
                <Button type="submit" disabled={submitting} className="w-full py-2.5">
                    {submitting ? "Giriş yapılıyor…" : "Defteri aç"}
                </Button>
                <p className="pt-2 text-sm text-ink-2">
                    Hesabın yok mu? <Link href="/register" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">Kayıt ol</Link>
                </p>
            </form>
        </AuthLayout>
    );
};

export default Login;
