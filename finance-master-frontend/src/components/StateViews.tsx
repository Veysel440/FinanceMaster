"use client";

import React from "react";
import { AlertTriangle, RotateCw } from "lucide-react";
import { useTranslations } from "next-intl";

/** Yükleniyor: dönen simge yerine defter satırı iskeleti. */
export function LoadingState({ label, rows = 4 }: { label?: string; rows?: number }) {
    const t = useTranslations("common.state");
    return (
        <div role="status" aria-live="polite" className="space-y-3 py-4">
            <span className="sr-only">{label ?? t("loading")}</span>
            {Array.from({ length: rows }).map((_, i) => (
                <div key={i} className="flex items-center gap-4" aria-hidden>
                    <div className="skeleton h-3" style={{ width: `${38 + ((i * 17) % 40)}%` }} />
                    <div className="skeleton ml-auto h-3 w-20" />
                </div>
            ))}
        </div>
    );
}

/**
 * Veri alınamadığında gösterilir. Finansal değerleri 0 göstermek yerine
 * hatayı açıkça söyler; kullanıcı bakiyesinin sıfır olduğunu sanmasın.
 */
export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
    const t = useTranslations("common.state");
    return (
        <div role="alert" className="flex flex-wrap items-start gap-3 rounded-[4px] border border-danger/40 bg-danger-wash p-4 text-sm text-ink">
            <AlertTriangle size={18} className="mt-0.5 shrink-0 text-danger" aria-hidden />
            <p className="min-w-0 flex-1">{message}</p>
            {onRetry && (
                <button
                    onClick={onRetry}
                    className="inline-flex items-center gap-1.5 rounded-[3px] border border-ink/30 px-3 py-1 font-medium hover:bg-paper"
                >
                    <RotateCw size={14} aria-hidden /> {t("retry")}
                </button>
            )}
        </div>
    );
}

/** Boş durum: ne olduğunu ve ilk adımı söyler. */
export function EmptyState({ title, hint, action }: { title: string; hint?: string; action?: React.ReactNode }) {
    return (
        <div className="ruled rounded-[4px] border border-dashed border-rule-strong px-6 py-10 text-center">
            <p className="font-serif text-lg font-semibold text-ink">{title}</p>
            {hint && <p className="mx-auto mt-1 max-w-[46ch] text-sm text-ink-2">{hint}</p>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
