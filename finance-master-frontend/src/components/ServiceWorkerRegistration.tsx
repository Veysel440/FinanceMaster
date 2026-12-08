"use client";

import { useEffect } from "react";

/**
 * Paylaş menüsü için service worker'ı kaydeder (ADR 0021). Çalışan betik
 * yalnızca POST /paylas isteğini karşılar; önbellek tutmaz. Desteklenmeyen
 * tarayıcıda (ya da kayıt başarısız olursa) uygulama aynen çalışır; SMS
 * yapıştırılarak girilir.
 */
export default function ServiceWorkerRegistration() {
    useEffect(() => {
        if (!("serviceWorker" in navigator)) return;
        navigator.serviceWorker.register("/sw.js", { scope: "/", updateViaCache: "none" }).catch(() => undefined);
    }, []);
    return null;
}
