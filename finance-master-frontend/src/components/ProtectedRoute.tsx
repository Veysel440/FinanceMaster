"use client";

import { useRouter } from "next/navigation";
import React, { useEffect } from "react";
import { useAuth } from "../context/AuthContext";
import { LoadingState } from "./StateViews";

/**
 * Oturum yoksa /login'e yönlendirir. Sayfa bileşeni yalnızca kullanıcı
 * doğrulandıktan sonra bağlanır; böylece sayfalar oturumsuz istek atmaz.
 */
const ProtectedRoute: React.FC<{ children: React.ReactNode }> = ({ children }) => {
    const { user, loading } = useAuth();
    const router = useRouter();

    useEffect(() => {
        if (!loading && !user) {
            router.replace("/login");
        }
    }, [user, loading, router]);

    if (loading || !user) return <LoadingState />;
    return <>{children}</>;
};

export default ProtectedRoute;
