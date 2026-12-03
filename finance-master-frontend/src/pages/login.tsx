import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/router";
import toast from "react-hot-toast";
import { useAuth } from "../context/AuthContext";
import { errorMessage } from "../api/axios";

const inputClass = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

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
        <form onSubmit={handleSubmit} className="mx-auto mt-24 max-w-md space-y-3 rounded-lg border bg-white p-8 shadow-md dark:border-gray-700 dark:bg-gray-800">
            <h1 className="text-xl font-bold">Giriş Yap</h1>
            {error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">{error}</p>}
            <label className="block text-sm">
                E-posta
                <input type="email" autoComplete="email" value={email} onChange={(e) => setEmail(e.target.value)} required className={inputClass} />
            </label>
            <label className="block text-sm">
                Şifre
                <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required className={inputClass} />
            </label>
            <button type="submit" disabled={submitting} className="w-full rounded bg-blue-600 p-2 text-white hover:bg-blue-700 disabled:opacity-60">
                {submitting ? "Giriş yapılıyor…" : "Giriş Yap"}
            </button>
            <p className="text-center text-sm">
                Hesabın yok mu? <Link href="/register" className="text-blue-600 hover:underline dark:text-blue-400">Kayıt ol</Link>
            </p>
        </form>
    );
};

export default Login;
