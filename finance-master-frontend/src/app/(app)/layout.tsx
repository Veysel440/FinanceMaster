"use client";

import React, { Suspense } from "react";
import DeletionBanner from "@/components/DeletionBanner";
import DemoBanner from "@/components/DemoBanner";
import Navbar from "@/components/Navbar";
import ProtectedRoute from "@/components/ProtectedRoute";
import ServiceWorkerRegistration from "@/components/ServiceWorkerRegistration";
import { QuickEntryProvider } from "@/components/QuickEntry";
import { LoadingState } from "@/components/StateViews";
import { useMoneyHidden } from "@/utils/privacy";

/**
 * Oturum gerektiren bölümlerin kabuğu: sol ray / alt menü, içerik alanı ve
 * her sayfadan açılan hızlı kayıt paneli.
 */
export default function AppLayout({ children }: { children: React.ReactNode }) {
    const hidden = useMoneyHidden();
    return (
        // useSearchParams kullanan sayfa ve bileşenler için sınır.
        <Suspense fallback={<LoadingState />}>
            <QuickEntryProvider>
                <ServiceWorkerRegistration />
                <Navbar />
                <DemoBanner />
                <DeletionBanner />
                <main id="icerik" className="pb-28 lg:pb-0 lg:pl-60">
                    <div className="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6 lg:px-10 lg:pt-10">
                        {/* Gizlilik modu değişince tutarlar yeniden biçimlensin diye içerik yeniden çizilir; veriler önbellekten gelir. */}
                        <ProtectedRoute key={hidden ? "gizli" : "acik"}>{children}</ProtectedRoute>
                    </div>
                </main>
            </QuickEntryProvider>
        </Suspense>
    );
}
