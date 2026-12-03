import React, { useEffect, useRef, useState } from "react";
import toast from "react-hot-toast";
import api, { errorMessage } from "../api/axios";
import ProfileAvatar from "../components/ProfileAvatar";
import { useAuth } from "../context/AuthContext";

const field = "w-full rounded border p-2 dark:border-gray-600 dark:bg-gray-900";
const MAX_PHOTO_BYTES = 2048 * 1024;

const emptyPassword = { current_password: "", password: "", password_confirmation: "" };

const Profile = () => {
    const { user, refreshUser } = useAuth();
    const [form, setForm] = useState({ name: "", email: "", current_password: "" });
    const [pw, setPw] = useState(emptyPassword);
    const [saving, setSaving] = useState(false);
    const [savingPw, setSavingPw] = useState(false);
    const [uploading, setUploading] = useState(false);
    const fileRef = useRef<HTMLInputElement | null>(null);

    useEffect(() => {
        if (user) setForm({ name: user.name, email: user.email, current_password: "" });
    }, [user]);

    const emailChanging = !!user && form.email.trim().toLowerCase() !== user.email.toLowerCase();

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const changePw = (e: React.ChangeEvent<HTMLInputElement>) => setPw((f) => ({ ...f, [e.target.name]: e.target.value }));

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload: Record<string, string> = { name: form.name, email: form.email };
        if (emailChanging) payload.current_password = form.current_password;
        try {
            await api.put("/profile", payload);
            await refreshUser();
            toast.success("Profil güncellendi.");
        } catch (err) {
            toast.error(errorMessage(err, "Profil güncellenemedi."));
        } finally {
            setSaving(false);
            setForm((f) => ({ ...f, current_password: "" }));
        }
    };

    const handlePassword = async (e: React.FormEvent) => {
        e.preventDefault();
        if (pw.password !== pw.password_confirmation) {
            toast.error("Yeni şifreler eşleşmiyor.");
            return;
        }
        setSavingPw(true);
        try {
            await api.put("/profile/password", pw);
            setPw(emptyPassword);
            toast.success("Şifren değiştirildi.");
        } catch (err) {
            toast.error(errorMessage(err, "Şifre değiştirilemedi."));
        } finally {
            setSavingPw(false);
        }
    };

    const uploadPhoto = async (file: File) => {
        if (!["image/jpeg", "image/png"].includes(file.type)) {
            toast.error("Yalnızca JPG veya PNG yükleyebilirsin.");
            return;
        }
        if (file.size > MAX_PHOTO_BYTES) {
            toast.error("Fotoğraf en fazla 2 MB olabilir.");
            return;
        }
        const data = new FormData();
        data.append("profile_photo", file);
        setUploading(true);
        try {
            await api.post("/profile/photo", data);
            await refreshUser();
            toast.success("Profil fotoğrafı güncellendi.");
        } catch (err) {
            toast.error(errorMessage(err, "Fotoğraf yüklenemedi."));
        } finally {
            setUploading(false);
            if (fileRef.current) fileRef.current.value = "";
        }
    };

    const removePhoto = async () => {
        try {
            await api.delete("/profile/photo");
            await refreshUser();
            toast.success("Profil fotoğrafı kaldırıldı.");
        } catch (err) {
            toast.error(errorMessage(err, "Fotoğraf kaldırılamadı."));
        }
    };

    return (
        <div className="mx-auto max-w-lg space-y-6 p-4">
            <h1 className="text-2xl font-bold">Profil</h1>

            <section className="flex items-center gap-4 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <span className="rounded-full bg-blue-600 text-white">
                    <ProfileAvatar user={user} size={72} />
                </span>
                <div className="space-y-2">
                    <div className="flex items-center gap-3">
                        <label className="inline-block cursor-pointer rounded bg-blue-600 px-3 py-1.5 text-sm text-white focus-within:ring-2 focus-within:ring-blue-400">
                            {uploading ? "Yükleniyor…" : "Fotoğraf yükle"}
                            <input
                                ref={fileRef}
                                type="file"
                                accept="image/jpeg,image/png"
                                className="sr-only"
                                disabled={uploading}
                                onChange={(e) => {
                                    const f = e.target.files?.[0];
                                    if (f) uploadPhoto(f);
                                }}
                            />
                        </label>
                        {user?.profile_photo_url && (
                            <button onClick={removePhoto} className="text-sm text-red-600 dark:text-red-400">Kaldır</button>
                        )}
                    </div>
                    <p className="text-xs opacity-70">JPG veya PNG, en fazla 2 MB.</p>
                </div>
            </section>

            <form onSubmit={handleSubmit} className="space-y-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <h2 className="font-semibold">Hesap bilgileri</h2>
                <label className="block text-sm">Ad Soyad
                    <input name="name" autoComplete="name" value={form.name} onChange={change} required maxLength={255} className={field} />
                </label>
                <label className="block text-sm">E-posta
                    <input name="email" type="email" autoComplete="email" value={form.email} onChange={change} required className={field} />
                </label>
                {emailChanging && (
                    <label className="block text-sm">Mevcut şifre (e-posta değişikliği için)
                        <input name="current_password" type="password" autoComplete="current-password" value={form.current_password} onChange={change} required className={field} />
                    </label>
                )}
                <button type="submit" disabled={saving} className="w-full rounded bg-blue-600 p-2 text-white disabled:opacity-60">
                    {saving ? "Kaydediliyor…" : "Kaydet"}
                </button>
            </form>

            <form onSubmit={handlePassword} className="space-y-3 rounded-lg bg-white p-4 shadow-sm dark:bg-gray-800">
                <h2 className="font-semibold">Şifre değiştir</h2>
                <label className="block text-sm">Mevcut şifre
                    <input name="current_password" type="password" autoComplete="current-password" value={pw.current_password} onChange={changePw} required className={field} />
                </label>
                <label className="block text-sm">Yeni şifre (en az 8 karakter)
                    <input name="password" type="password" autoComplete="new-password" minLength={8} value={pw.password} onChange={changePw} required className={field} />
                </label>
                <label className="block text-sm">Yeni şifre (tekrar)
                    <input name="password_confirmation" type="password" autoComplete="new-password" value={pw.password_confirmation} onChange={changePw} required className={field} />
                </label>
                <p className="text-xs opacity-70">Şifren değişince diğer cihazlardaki oturumların kapanır.</p>
                <button type="submit" disabled={savingPw} className="w-full rounded bg-blue-600 p-2 text-white disabled:opacity-60">
                    {savingPw ? "Değiştiriliyor…" : "Şifreyi değiştir"}
                </button>
            </form>
        </div>
    );
};

export default Profile;
