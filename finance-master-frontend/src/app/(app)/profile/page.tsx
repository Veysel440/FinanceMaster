"use client";

import React, { useRef, useState } from "react";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage } from "@/api/axios";
import ProfileAvatar from "@/components/ProfileAvatar";
import TwoFactorSection from "@/components/TwoFactorSection";
import AccountDataSection from "@/components/AccountDataSection";
import { Button, PageHeader, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";

const MAX_PHOTO_BYTES = 2048 * 1024;

const emptyPassword = { current_password: "", password: "", password_confirmation: "" };

const Profile = () => {
    const t = useTranslations("profile");
    const { user, refreshUser } = useAuth();
    // Sayfa yalnız oturum doğrulandıktan sonra bağlanır; başlangıç değerleri kullanıcıdan alınır.
    const [form, setForm] = useState({ name: user?.name ?? "", email: user?.email ?? "", current_password: "" });
    const [pw, setPw] = useState(emptyPassword);
    const [saving, setSaving] = useState(false);
    const [savingPw, setSavingPw] = useState(false);
    const [uploading, setUploading] = useState(false);
    const fileRef = useRef<HTMLInputElement | null>(null);

    const emailChanging = !!user && form.email.trim().toLowerCase() !== user.email.toLowerCase();

    const change = (e: React.ChangeEvent<HTMLInputElement>) => setForm((f) => ({ ...f, [e.target.name]: e.target.value }));
    const changePw = (e: React.ChangeEvent<HTMLInputElement>) => setPw((f) => ({ ...f, [e.target.name]: e.target.value }));

    const handleSubmit = async (e: React.FormEvent) => {
        e.preventDefault();
        setSaving(true);
        const payload: Record<string, string> = { name: form.name, email: form.email };
        if (emailChanging) payload.current_password = form.current_password;
        try {
            const res = await api.put<{ data?: { email_change_pending?: boolean } }>("/profile", payload);
            await refreshUser();
            if (res.data.data?.email_change_pending) {
                toast.success(t("account.verificationSent"));
                // Adres doğrulanana kadar değişmez: alan mevcut adrese döner, bekleyen adres ayrıca gösterilir.
                setForm((f) => ({ ...f, email: user?.email ?? f.email }));
            } else {
                toast.success(t("account.updated"));
            }
        } catch (err) {
            toast.error(errorMessage(err, t("account.updateFailed")));
        } finally {
            setSaving(false);
            setForm((f) => ({ ...f, current_password: "" }));
        }
    };

    const cancelEmailChange = async () => {
        try {
            await api.delete("/profile/email-change");
            await refreshUser();
            toast.success(t("account.cancelled"));
        } catch (err) {
            toast.error(errorMessage(err, t("account.cancelFailed")));
        }
    };

    const handlePassword = async (e: React.FormEvent) => {
        e.preventDefault();
        if (pw.password !== pw.password_confirmation) {
            toast.error(t("password.mismatch"));
            return;
        }
        setSavingPw(true);
        try {
            await api.put("/profile/password", pw);
            setPw(emptyPassword);
            toast.success(t("password.changed"));
        } catch (err) {
            toast.error(errorMessage(err, t("password.changeFailed")));
        } finally {
            setSavingPw(false);
        }
    };

    const uploadPhoto = async (file: File) => {
        if (!["image/jpeg", "image/png"].includes(file.type)) {
            toast.error(t("photo.invalidType"));
            return;
        }
        if (file.size > MAX_PHOTO_BYTES) {
            toast.error(t("photo.tooLarge"));
            return;
        }
        const data = new FormData();
        data.append("profile_photo", file);
        setUploading(true);
        try {
            await api.post("/profile/photo", data);
            await refreshUser();
            toast.success(t("photo.updated"));
        } catch (err) {
            toast.error(errorMessage(err, t("photo.uploadFailed")));
        } finally {
            setUploading(false);
            if (fileRef.current) fileRef.current.value = "";
        }
    };

    const removePhoto = async () => {
        try {
            await api.delete("/profile/photo");
            await refreshUser();
            toast.success(t("photo.removed"));
        } catch (err) {
            toast.error(errorMessage(err, t("photo.removeFailed")));
        }
    };

    return (
        <div className="settle max-w-3xl">
            <PageHeader title={t("header.title")} note={user?.is_demo ? t("demo.note") : user?.email} />

            {user?.is_demo && (
                <p role="note" className="mb-8 rounded-[3px] border border-accent/50 bg-accent/8 p-3 text-sm text-ink-2">{t("demo.locked")}</p>
            )}

            {!user?.is_demo && (
            <section aria-label={t("photo.ariaLabel")} className="mb-10 flex flex-wrap items-center gap-5">
                <span className="rounded-full bg-cloth text-cloth-ink ring-1 ring-rule-strong">
                    <ProfileAvatar user={user} size={80} />
                </span>
                <div className="space-y-2">
                    <div className="flex flex-wrap items-center gap-2">
                        <label className="inline-flex cursor-pointer items-center rounded-[3px] border border-rule-strong px-3 py-2 text-sm text-ink transition-colors hover:border-ink-3 hover:bg-paper-2 has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-accent">
                            {uploading ? t("photo.uploading") : t("photo.upload")}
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
                            <Button variant="danger" onClick={removePhoto}>{t("photo.remove")}</Button>
                        )}
                    </div>
                    <p className="text-xs text-ink-3">{t("photo.hint")}</p>
                </div>
            </section>
            )}

            {/* Demo hesabında adres, ad ve parola değişmez (sunucu da 403 döner). */}
            <fieldset disabled={!!user?.is_demo} className="grid gap-10 disabled:opacity-60 md:grid-cols-2">
                <form onSubmit={handleSubmit} aria-labelledby="hesap-baslik" className="space-y-4">
                    <h2 id="hesap-baslik" className="border-b border-ink pb-1.5 font-serif text-lg font-semibold">{t("account.title")}</h2>
                    <label className={labelClass}>{t("account.name")}
                        <input name="name" autoComplete="name" value={form.name} onChange={change} required maxLength={255} className={fieldClass} />
                    </label>
                    <label className={labelClass}>{t("account.email")}
                        <input name="email" type="email" autoComplete="email" value={form.email} onChange={change} required className={fieldClass} />
                    </label>
                    {user?.pending_email && (
                        <div role="status" className="rounded-[3px] border border-accent/50 bg-accent/8 p-3 text-sm">
                            <p className="font-semibold text-ink">{t("account.pendingTitle")}</p>
                            <p className="mt-1 break-words text-ink-2">{t("account.pending", { email: user.pending_email })}</p>
                            <Button type="button" variant="link" onClick={cancelEmailChange} className="mt-1 -ml-1">{t("account.cancelPending")}</Button>
                        </div>
                    )}
                    {emailChanging && (
                        <label className={labelClass}>{t("account.currentPassword")} <span className="font-normal text-ink-3">{t("account.currentPasswordHint")}</span>
                            <input name="current_password" type="password" autoComplete="current-password" value={form.current_password} onChange={change} required className={fieldClass} />
                        </label>
                    )}
                    <Button type="submit" disabled={saving}>{saving ? t("account.saving") : t("account.save")}</Button>
                </form>

                <form onSubmit={handlePassword} aria-labelledby="sifre-baslik" className="space-y-4">
                    <h2 id="sifre-baslik" className="border-b border-ink pb-1.5 font-serif text-lg font-semibold">{t("password.title")}</h2>
                    <label className={labelClass}>{t("password.current")}
                        <input name="current_password" type="password" autoComplete="current-password" value={pw.current_password} onChange={changePw} required className={fieldClass} />
                    </label>
                    <label className={labelClass}>{t("password.new")} <span className="font-normal text-ink-3">{t("password.newHint")}</span>
                        <input name="password" type="password" autoComplete="new-password" minLength={8} value={pw.password} onChange={changePw} required className={fieldClass} />
                    </label>
                    <label className={labelClass}>{t("password.confirm")}
                        <input name="password_confirmation" type="password" autoComplete="new-password" value={pw.password_confirmation} onChange={changePw} required className={fieldClass} />
                    </label>
                    <p className="text-xs text-ink-3">{t("password.note")}</p>
                    <Button type="submit" disabled={savingPw}>{savingPw ? t("password.changing") : t("password.submit")}</Button>
                </form>
            </fieldset>

            {/* Demo hesabında iki adımlı doğrulama kapalıdır (sunucu da 403 döner). */}
            {user && !user.is_demo && <TwoFactorSection />}

            {/* Verileri indirme ve hesap silme; demo hesabı çıkışta zaten silinir. */}
            {user && !user.is_demo && <AccountDataSection />}
        </div>
    );
};

export default Profile;
