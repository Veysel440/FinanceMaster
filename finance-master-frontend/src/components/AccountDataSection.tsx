"use client";

import React, { useState } from "react";
import Link from "next/link";
import { useLocale, useTranslations } from "next-intl";
import toast from "react-hot-toast";
import type { AxiosError } from "axios";
import api, { errorMessage, type ApiError } from "@/api/axios";
import { Button, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { formatDateTime, isoDate } from "@/utils/format";

type Mode = "idle" | "export" | "delete";

/**
 * Kişisel veri hakları: bütün verilerin bir kopyasını indirmek ve hesabı
 * silmek. İkisi de mevcut şifreyi ister. Silme, sunucudaki bekleme süresi
 * dolunca gerçekleşir; o zamana kadar iptal edilebilir.
 */
export default function AccountDataSection() {
    const t = useTranslations("dataRights");
    const tp = useTranslations("privacy");
    const locale = useLocale();
    const { user, refreshUser, logout } = useAuth();
    const [mode, setMode] = useState<Mode>("idle");
    const [password, setPassword] = useState("");
    const [code, setCode] = useState("");
    const [confirmEmail, setConfirmEmail] = useState("");
    const [busy, setBusy] = useState(false);

    if (!user) return null;
    const pending = user.deletion_scheduled_for ?? null;
    const needsCode = !!user.two_factor_enabled;

    const close = () => {
        setMode("idle");
        setPassword("");
        setCode("");
        setConfirmEmail("");
    };

    const exportData = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            // Dosya bellekte bir kez oluşturulur, indirilir ve bağlantısı hemen bırakılır.
            const res = await api.post<Blob>("/profile/export", { password }, { responseType: "blob" });
            const url = URL.createObjectURL(res.data);
            const a = document.createElement("a");
            a.href = url;
            a.download = `financemaster-${isoDate(new Date())}.json`;
            a.click();
            URL.revokeObjectURL(url);
            toast.success(t("export.done"));
            close();
        } catch (err) {
            toast.error(await blobErrorMessage(err, t("export.failed")));
            setPassword("");
        } finally {
            setBusy(false);
        }
    };

    const requestDeletion = async (e: React.FormEvent) => {
        e.preventDefault();
        if (confirmEmail.trim().toLowerCase() !== user.email.toLowerCase()) {
            toast.error(t("delete.confirmMismatch"));
            return;
        }
        setBusy(true);
        try {
            const res = await api.post<{ data: { deleted: boolean; deletion_scheduled_for: string | null } }>(
                "/profile/deletion",
                needsCode ? { password, code } : { password },
            );
            if (res.data.data.deleted) {
                // Hesap hemen silindi; sunucu oturumu kapattı. İstemci durumu da temizlenir.
                await logout().catch(() => undefined);
                // eslint-disable-next-line @next/next/no-location-assign-relative-destination -- bilinçli tam sayfa geçişi
                window.location.assign("/login");
                return;
            }
            await refreshUser();
            toast.success(t("delete.scheduled", { date: formatDateTime(res.data.data.deletion_scheduled_for ?? "", locale) }));
            close();
        } catch (err) {
            toast.error(errorMessage(err, t("delete.failed")));
            setPassword("");
            setCode("");
        } finally {
            setBusy(false);
        }
    };

    const cancelDeletion = async () => {
        setBusy(true);
        try {
            await api.delete("/profile/deletion");
            await refreshUser();
            toast.success(t("banner.cancelled"));
        } catch (err) {
            toast.error(errorMessage(err, t("banner.cancelFailed")));
        } finally {
            setBusy(false);
        }
    };

    const passwordField = (
        <label className={labelClass}>
            {t("password")}
            <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required autoFocus className={fieldClass} />
        </label>
    );

    return (
        <section aria-labelledby="veri-baslik" className="mt-12 max-w-xl space-y-8">
            <h2 id="veri-baslik" className="border-b border-ink pb-1.5 font-serif text-lg font-semibold">{t("title")}</h2>
            <p className="text-sm text-ink-2">
                <Link href="/gizlilik" className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">{tp("link")}</Link>
            </p>

            <div className="space-y-3">
                <h3 className="text-sm font-semibold text-ink">{t("export.title")}</h3>
                <p className="text-sm text-ink-2">{t("export.intro")}</p>
                {mode === "export" ? (
                    <form onSubmit={exportData} className="space-y-3">
                        {passwordField}
                        <div className="flex gap-2">
                            <Button type="submit" disabled={busy}>{busy ? t("export.preparing") : t("export.submit")}</Button>
                            <Button type="button" variant="quiet" onClick={close}>{t("cancel")}</Button>
                        </div>
                    </form>
                ) : (
                    <Button variant="quiet" onClick={() => setMode("export")} disabled={mode !== "idle"}>{t("export.start")}</Button>
                )}
            </div>

            <div className="space-y-3 rounded-[3px] border border-danger/40 p-4">
                <h3 className="text-sm font-semibold text-danger">{t("delete.title")}</h3>
                {pending ? (
                    <>
                        <p role="status" className="text-sm text-ink">{t("delete.pending", { date: formatDateTime(pending, locale) })}</p>
                        <Button onClick={cancelDeletion} disabled={busy}>{t("banner.cancel")}</Button>
                    </>
                ) : mode === "delete" ? (
                    <form onSubmit={requestDeletion} className="space-y-3">
                        <ul className="list-disc space-y-1 pl-5 text-sm text-ink-2">
                            <li>{t("delete.what")}</li>
                            <li>{t("delete.grace")}</li>
                            <li>{t("delete.exportFirst")}</li>
                        </ul>
                        {passwordField}
                        {needsCode && (
                            <label className={labelClass}>
                                {t("delete.code")}
                                <input autoComplete="one-time-code" maxLength={32} value={code} onChange={(e) => setCode(e.target.value)} required className={`${fieldClass} max-w-56 font-mono tracking-wider`} />
                            </label>
                        )}
                        <label className={labelClass}>
                            {t.rich("delete.confirmLabel", { email: user.email, b: (c) => <span className="font-mono text-ink">{c}</span> })}
                            <input type="email" autoComplete="off" value={confirmEmail} onChange={(e) => setConfirmEmail(e.target.value)} required className={fieldClass} />
                        </label>
                        <div className="flex gap-2">
                            <Button type="submit" variant="danger" disabled={busy} className="border border-danger/50 px-3 py-2">
                                {busy ? t("delete.submitting") : t("delete.submit")}
                            </Button>
                            <Button type="button" variant="quiet" onClick={close}>{t("cancel")}</Button>
                        </div>
                    </form>
                ) : (
                    <>
                        <p className="text-sm text-ink-2">{t("delete.intro")}</p>
                        <Button variant="danger" onClick={() => setMode("delete")} disabled={mode !== "idle"} className="border border-danger/50 px-3 py-2">
                            {t("delete.start")}
                        </Button>
                    </>
                )}
            </div>
        </section>
    );
}

/** responseType "blob" ile hata gövdesi de Blob gelir; zarftan mesaj çıkarılır. */
async function blobErrorMessage(err: unknown, fallback: string): Promise<string> {
    const data = (err as AxiosError<unknown>).response?.data;
    if (data instanceof Blob) {
        try {
            const parsed = JSON.parse(await data.text()) as ApiError;
            const first = parsed.errors ? Object.values(parsed.errors)[0]?.[0] : undefined;
            return first ?? parsed.message ?? fallback;
        } catch {
            return fallback;
        }
    }
    return errorMessage(err, fallback);
}
