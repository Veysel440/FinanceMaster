"use client";

import React, { useEffect, useState } from "react";
import QRCode from "qrcode";
import { useTranslations } from "next-intl";
import toast from "react-hot-toast";
import api, { errorMessage, unwrap } from "@/api/axios";
import { Button, Tag, fieldClass, labelClass } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";

type Setup = { secret: string; otpauth_url: string };

/**
 * Akış: şifre → karekod + anahtar → uygulamadaki kod → kurtarma kodları.
 * Gizli anahtar ve kurtarma kodları yalnızca bileşen belleğinde durur; hiçbir
 * yere (yerel depolama, sorgu önbelleği) yazılmaz ve bölüm kapanınca silinir.
 * Karekod tarayıcıda çizilir, anahtar başka bir sunucuya gitmez.
 */
type Step =
    | { kind: "idle" }
    | { kind: "password"; purpose: "enable" | "regenerate" }
    | { kind: "scan"; setup: Setup; qr: string | null }
    | { kind: "codes"; codes: string[] }
    | { kind: "disable" };

export default function TwoFactorSection() {
    const t = useTranslations("profile.twoFactor");
    const { user, refreshUser } = useAuth();
    const enabled = !!user?.two_factor_enabled;
    const [step, setStep] = useState<Step>({ kind: "idle" });
    const [password, setPassword] = useState("");
    const [code, setCode] = useState("");
    const [busy, setBusy] = useState(false);

    // Karekod, adres değişince yeniden çizilir; çizilemezse elle giriş anahtarı yine görünür.
    const scanUrl = step.kind === "scan" ? step.setup.otpauth_url : null;
    useEffect(() => {
        if (!scanUrl) return;
        let alive = true;
        QRCode.toDataURL(scanUrl, { errorCorrectionLevel: "M", margin: 1, width: 192, color: { dark: "#000000", light: "#ffffff" } })
            .then((qr) => alive && setStep((s) => (s.kind === "scan" && s.setup.otpauth_url === scanUrl ? { ...s, qr } : s)))
            .catch(() => undefined);
        return () => {
            alive = false;
        };
    }, [scanUrl]);

    const reset = () => {
        setStep({ kind: "idle" });
        setPassword("");
        setCode("");
    };

    const submitPassword = async (e: React.FormEvent) => {
        e.preventDefault();
        if (step.kind !== "password") return;
        setBusy(true);
        try {
            if (step.purpose === "enable") {
                const setup = unwrap<Setup>(await api.post("/profile/two-factor", { password }));
                setStep({ kind: "scan", setup, qr: null });
            } else {
                const res = unwrap<{ recovery_codes: string[] }>(await api.post("/profile/two-factor/recovery-codes", { password }));
                setStep({ kind: "codes", codes: res.recovery_codes });
                toast.success(t("regenerated"));
            }
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        } finally {
            setPassword("");
            setBusy(false);
        }
    };

    const confirm = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            const res = unwrap<{ recovery_codes: string[] }>(await api.post("/profile/two-factor/confirm", { code }));
            setStep({ kind: "codes", codes: res.recovery_codes });
            await refreshUser();
            toast.success(t("enabled"));
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
        } finally {
            setCode("");
            setBusy(false);
        }
    };

    const disable = async (e: React.FormEvent) => {
        e.preventDefault();
        setBusy(true);
        try {
            await api.delete("/profile/two-factor", { data: { password, code } });
            await refreshUser();
            reset();
            toast.success(t("disabled"));
        } catch (err) {
            toast.error(errorMessage(err, t("failed")));
            setPassword("");
            setCode("");
        } finally {
            setBusy(false);
        }
    };

    const copyCodes = async (codes: string[]) => {
        try {
            await navigator.clipboard.writeText(codes.join("\n"));
            toast.success(t("codes.copied"));
        } catch {
            toast.error(t("codes.copyFailed"));
        }
    };

    const downloadCodes = (codes: string[]) => {
        const text = `${t("codes.fileHeader", { email: user?.email ?? "" })}\n\n${codes.join("\n")}\n`;
        const url = URL.createObjectURL(new Blob([text], { type: "text/plain;charset=utf-8" }));
        const a = document.createElement("a");
        a.href = url;
        a.download = "financemaster-kurtarma-kodlari.txt";
        a.click();
        URL.revokeObjectURL(url);
    };

    return (
        <section aria-labelledby="iki-adim-baslik" className="mt-12 max-w-xl space-y-4">
            <h2 id="iki-adim-baslik" className="flex items-center gap-3 border-b border-ink pb-1.5 font-serif text-lg font-semibold">
                {t("title")}
                <Tag tone={enabled ? "good" : "plain"}>{enabled ? t("on") : t("off")}</Tag>
            </h2>
            <p className="text-sm text-ink-2">{enabled ? t("onIntro") : t("offIntro")}</p>

            {step.kind === "idle" && (
                <div className="flex flex-wrap gap-2">
                    {enabled ? (
                        <>
                            <Button variant="quiet" onClick={() => setStep({ kind: "password", purpose: "regenerate" })}>{t("regenerate")}</Button>
                            <Button variant="danger" onClick={() => setStep({ kind: "disable" })}>{t("disable")}</Button>
                        </>
                    ) : (
                        <Button onClick={() => setStep({ kind: "password", purpose: "enable" })}>{t("enable")}</Button>
                    )}
                </div>
            )}

            {step.kind === "password" && (
                <form onSubmit={submitPassword} className="space-y-3">
                    <label className={labelClass}>
                        {t("password")} <span className="font-normal text-ink-3">{t("passwordHint")}</span>
                        <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required autoFocus className={fieldClass} />
                    </label>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={busy}>{busy ? t("working") : t("continue")}</Button>
                        <Button type="button" variant="quiet" onClick={reset}>{t("cancel")}</Button>
                    </div>
                </form>
            )}

            {step.kind === "scan" && (
                <form onSubmit={confirm} className="space-y-4">
                    <ol className="list-decimal space-y-1 pl-5 text-sm text-ink-2">
                        <li>{t("scan.step1")}</li>
                        <li>{t("scan.step2")}</li>
                    </ol>
                    <div className="flex flex-wrap items-start gap-5">
                        {/* Karekod her temada siyah-beyaz kalır; uygulamalar ancak böyle okur. */}
                        <div className="grid h-[200px] w-[200px] shrink-0 place-items-center rounded-[3px] border border-rule-strong bg-white p-1">
                            {step.qr ? (
                                // eslint-disable-next-line @next/next/no-img-element -- data: URL, next/image gereksiz
                                <img src={step.qr} width={192} height={192} alt={t("scan.qrAlt")} />
                            ) : (
                                <span className="text-xs text-black/60">{t("scan.qrLoading")}</span>
                            )}
                        </div>
                        <div className="min-w-0 space-y-1 text-sm">
                            <p className="text-ink-2">{t("scan.manual")}</p>
                            <code className="block break-all rounded-[3px] bg-paper-2 px-2 py-1.5 font-mono text-[0.95rem] tracking-wider text-ink select-all">
                                {step.setup.secret.match(/.{1,4}/g)?.join(" ")}
                            </code>
                        </div>
                    </div>
                    <label className={labelClass}>
                        {t("scan.code")}
                        <input
                            inputMode="numeric"
                            autoComplete="one-time-code"
                            pattern="[0-9 ]{6,7}"
                            maxLength={7}
                            value={code}
                            onChange={(e) => setCode(e.target.value.replace(/[^0-9 ]/g, ""))}
                            required
                            className={`${fieldClass} max-w-40 font-mono text-lg tracking-[0.3em]`}
                        />
                    </label>
                    <div className="flex gap-2">
                        <Button type="submit" disabled={busy}>{busy ? t("working") : t("scan.confirm")}</Button>
                        <Button type="button" variant="quiet" onClick={reset}>{t("cancel")}</Button>
                    </div>
                </form>
            )}

            {step.kind === "codes" && (
                <div className="space-y-3 rounded-[3px] border border-accent/50 bg-accent/8 p-4">
                    <p className="text-sm font-semibold text-ink">{t("codes.title")}</p>
                    <p className="text-sm text-ink-2">{t("codes.intro")}</p>
                    <ul className="grid grid-cols-2 gap-x-6 gap-y-1 font-mono text-[0.95rem] text-ink" aria-label={t("codes.title")}>
                        {step.codes.map((c) => <li key={c} className="select-all">{c}</li>)}
                    </ul>
                    <div className="flex flex-wrap gap-2 pt-1">
                        <Button type="button" variant="quiet" onClick={() => copyCodes(step.codes)}>{t("codes.copy")}</Button>
                        <Button type="button" variant="quiet" onClick={() => downloadCodes(step.codes)}>{t("codes.download")}</Button>
                        <Button type="button" onClick={reset}>{t("codes.done")}</Button>
                    </div>
                </div>
            )}

            {step.kind === "disable" && (
                <form onSubmit={disable} className="space-y-3">
                    <p className="text-sm text-ink-2">{t("disableIntro")}</p>
                    <label className={labelClass}>
                        {t("password")}
                        <input type="password" autoComplete="current-password" value={password} onChange={(e) => setPassword(e.target.value)} required autoFocus className={fieldClass} />
                    </label>
                    <label className={labelClass}>
                        {t("disableCode")}
                        <input autoComplete="one-time-code" maxLength={32} value={code} onChange={(e) => setCode(e.target.value)} required className={`${fieldClass} max-w-56 font-mono tracking-wider`} />
                    </label>
                    <div className="flex gap-2">
                        <Button type="submit" variant="danger" disabled={busy}>{busy ? t("working") : t("disableConfirm")}</Button>
                        <Button type="button" variant="quiet" onClick={reset}>{t("cancel")}</Button>
                    </div>
                </form>
            )}
        </section>
    );
}
