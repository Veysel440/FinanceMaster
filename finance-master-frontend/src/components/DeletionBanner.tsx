"use client";

import React, { useState } from "react";
import { useLocale, useTranslations } from "next-intl";
import toast from "react-hot-toast";
import { TriangleAlert } from "lucide-react";
import api, { errorMessage } from "@/api/axios";
import { Button } from "@/components/ui";
import { useAuth } from "@/context/AuthContext";
import { formatDateTime } from "@/utils/format";

/**
 * Hesap silinmek üzere işaretlendiyse her sayfanın üstünde durur: ne zaman
 * silineceğini söyler ve tek tıkla iptal ettirir. İsteği kullanıcı yapmadıysa
 * (ele geçirilmiş oturum) fark etmesi için bant kapatılamaz.
 */
export default function DeletionBanner() {
    const { user, refreshUser } = useAuth();
    const t = useTranslations("dataRights.banner");
    const locale = useLocale();
    const [busy, setBusy] = useState(false);

    if (!user?.deletion_scheduled_for) return null;

    const cancel = async () => {
        setBusy(true);
        try {
            await api.delete("/profile/deletion");
            await refreshUser();
            toast.success(t("cancelled"));
        } catch (err) {
            toast.error(errorMessage(err, t("cancelFailed")));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div role="alert" className="border-b border-danger/40 bg-danger-wash px-4 py-2 text-sm text-ink lg:pl-64">
            <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-1">
                <TriangleAlert size={16} aria-hidden className="shrink-0 text-danger" />
                <p className="min-w-0 flex-1">
                    <span className="font-semibold">{t("title")}</span>{" "}
                    {t("body", { date: formatDateTime(user.deletion_scheduled_for, locale) })}
                </p>
                <Button variant="link" onClick={cancel} disabled={busy}>{busy ? t("cancelling") : t("cancel")}</Button>
            </div>
        </div>
    );
}
