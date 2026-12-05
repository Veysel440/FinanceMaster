"use client";

import React, { Suspense, useEffect, useRef, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import { useTranslations } from "next-intl";
import api, { errorMessage } from "@/api/axios";
import AuthLayout from "@/components/AuthLayout";
import { useAuth } from "@/context/AuthContext";

type State = { kind: "checking" } | { kind: "success" } | { kind: "error"; message: string };

/**
 * E-postadaki doğrulama bağlantısının açıldığı sayfa. Oturum gerekmez.
 * Belirteç okunduktan hemen sonra adres çubuğundan silinir (geçmişte ve
 * ekran paylaşımında görünmesin); sunucuya yalnızca istek gövdesinde gider.
 */
function Verify() {
    const t = useTranslations("auth.emailChange");
    const params = useSearchParams();
    const { user, refreshUser } = useAuth();
    // Belirteç ilk çizimde bir kez okunur; adres çubuğu temizlense de değer korunur.
    const [token] = useState(() => params.get("token"));
    const [state, setState] = useState<State>(() =>
        token ? { kind: "checking" } : { kind: "error", message: t("missing") },
    );
    const started = useRef(false);

    useEffect(() => {
        if (started.current) return;
        started.current = true;
        window.history.replaceState(null, "", window.location.pathname);
        if (!token) return;
        api.post("/email-change/confirm", { token })
            .then(async () => {
                setState({ kind: "success" });
                await refreshUser().catch(() => undefined);
            })
            .catch((err) => setState({ kind: "error", message: errorMessage(err, t("failed")) }));
    }, [token, refreshUser, t]);

    return (
        <AuthLayout title={t("title")}>
            {state.kind === "checking" && <p role="status" className="text-sm text-ink-2">{t("checking")}</p>}
            {state.kind === "success" && <p role="status" className="rounded-[3px] border border-income/40 p-3 text-sm text-ink">{t("success")}</p>}
            {state.kind === "error" && <p role="alert" className="rounded-[3px] border border-danger/40 bg-danger-wash p-3 text-sm text-ink">{state.message}</p>}
            {state.kind !== "checking" && (
                <p className="pt-4 text-sm">
                    <Link href={user ? "/profile" : "/login"} className="font-medium text-accent underline underline-offset-2 hover:text-accent-hover">
                        {user ? t("toProfile") : t("toLogin")}
                    </Link>
                </p>
            )}
        </AuthLayout>
    );
}

export default function EmailVerifyPage() {
    return (
        <Suspense>
            <Verify />
        </Suspense>
    );
}
