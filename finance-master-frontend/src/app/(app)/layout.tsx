"use client";

import React, { Suspense } from "react";
import Navbar from "@/components/Navbar";
import ProtectedRoute from "@/components/ProtectedRoute";
import { LoadingState } from "@/components/StateViews";

/** Oturum gerektiren bölümlerin kabuğu: sol ray / alt menü ve içerik alanı. */
export default function AppLayout({ children }: { children: React.ReactNode }) {
    return (
        <>
            <Navbar />
            <main id="icerik" className="pb-28 lg:pb-0 lg:pl-60">
                <div className="mx-auto max-w-6xl px-4 pt-6 pb-10 sm:px-6 lg:px-10 lg:pt-10">
                    <ProtectedRoute>
                        {/* useSearchParams kullanan sayfalar için sınır. */}
                        <Suspense fallback={<LoadingState />}>{children}</Suspense>
                    </ProtectedRoute>
                </div>
            </main>
        </>
    );
}
