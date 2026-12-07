"use client";

import React, { useState } from "react";
import { useTranslations } from "next-intl";
import { FlaskConical } from "lucide-react";
import { useAuth } from "@/context/AuthContext";
import { useDemoStatus } from "@/hooks/useDemoStatus";
import { useRegistrationStatus } from "@/hooks/useRegistrationStatus";
import { Button } from "@/components/ui";

/**
 * Demo hesabında her sayfanın üstünde durur: verinin örnek ve geçici olduğunu,
 * çıkışta silineceğini söyler ve (kayıt açıksa) kendi hesabını açmaya yönlendirir.
 */
export default function DemoBanner() {
    const { user, logout } = useAuth();
    const status = useDemoStatus();
    const registration = useRegistrationStatus();
    const t = useTranslations("demo.banner");
    const [leaving, setLeaving] = useState(false);

    if (!user?.is_demo) return null;

    const createOwn = async () => {
        setLeaving(true);
        try {
            await logout();
        } finally {
            // Tam sayfa geçişi: oturumsuz kalan korumalı sayfanın /login yönlendirmesiyle yarışmaz
            // ve demo hesabından istemcide hiçbir durum kalmaz.
            // eslint-disable-next-line @next/next/no-location-assign-relative-destination -- bilinçli tam sayfa geçişi
            window.location.assign("/register");
        }
    };

    const hours = status.data?.ttl_hours || 24;

    return (
        <div role="note" className="border-b border-accent/40 bg-accent/10 px-4 py-2 text-sm text-ink lg:pl-64">
            <div className="mx-auto flex max-w-6xl flex-wrap items-center gap-x-4 gap-y-1">
                <FlaskConical size={16} aria-hidden className="shrink-0 text-accent" />
                <p className="min-w-0 flex-1">
                    <span className="font-semibold">{t("title")}</span> {t("body", { hours })}
                </p>
                {registration.data?.enabled !== false && (
                    <Button variant="link" onClick={createOwn} disabled={leaving}>{t("createOwn")}</Button>
                )}
            </div>
        </div>
    );
}
