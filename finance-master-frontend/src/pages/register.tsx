import React, { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/router";
import toast from "react-hot-toast";
import { useAuth } from "../context/AuthContext";
import { errorMessage } from "../api/axios";

const inputClass = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";

const Register = () => {
    const { register, user } = useAuth();
    const router = useRouter();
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
            setError("Şifreler eşleşmiyor.");
            return;
        }
        setSubmitting(true);
        setError(null);
        try {
            await register(form);
            toast.success("Hesabın oluşturuldu!");
            router.push("/");
        } catch (err) {
            setError(errorMessage(err, "Kayıt oluşturulamadı."));
        } finally {
            setSubmitting(false);
        }
    };

    return (
        <form onSubmit={handleSubmit} className="mx-auto mt-16 max-w-md space-y-3 rounded-lg border bg-white p-8 shadow-md dark:border-gray-700 dark:bg-gray-800">
            <h1 className="text-xl font-bold">Kayıt Ol</h1>
            {error && <p role="alert" className="rounded bg-red-50 p-2 text-sm text-red-700 dark:bg-red-950/40 dark:text-red-200">{error}</p>}
            <label className="block text-sm">
                Ad Soyad
                <input name="name" autoComplete="name" value={form.name} onChange={change} required className={inputClass} />
            </label>
            <label className="block text-sm">
                E-posta
                <input name="email" type="email" autoComplete="email" value={form.email} onChange={change} required className={inputClass} />
            </label>
            <label className="block text-sm">
                Şifre (en az 8 karakter)
                <input name="password" type="password" autoComplete="new-password" minLength={8} value={form.password} onChange={change} required className={inputClass} />
            </label>
            <label className="block text-sm">
                Şifre (tekrar)
                <input name="password_confirmation" type="password" autoComplete="new-password" value={form.password_confirmation} onChange={change} required className={inputClass} />
            </label>
            <button type="submit" disabled={submitting} className="w-full rounded bg-blue-600 p-2 text-white hover:bg-blue-700 disabled:opacity-60">
                {submitting ? "Oluşturuluyor…" : "Kayıt Ol"}
            </button>
            <p className="text-center text-sm">
                Zaten hesabın var mı? <Link href="/login" className="text-blue-600 hover:underline dark:text-blue-400">Giriş yap</Link>
            </p>
        </form>
    );
};

export default Register;
