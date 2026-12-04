import React from "react";

export function LoadingState({ label = "Yükleniyor…" }: { label?: string }) {
    return (
        <div role="status" aria-live="polite" className="flex items-center justify-center gap-3 py-16 text-sm opacity-70">
            <span className="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent" aria-hidden />
            {label}
        </div>
    );
}

/**
 * Veri alınamadığında gösterilir. Finansal değerleri 0 göstermek yerine
 * hatayı açıkça söyler; kullanıcı bakiyesinin sıfır olduğunu sanmasın.
 */
export function ErrorState({ message, onRetry }: { message: string; onRetry?: () => void }) {
    return (
        <div role="alert" className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
            <p>{message}</p>
            {onRetry && (
                <button onClick={onRetry} className="mt-3 rounded-md border border-current px-3 py-1 font-medium">
                    Tekrar dene
                </button>
            )}
        </div>
    );
}

export function EmptyState({ title, hint }: { title: string; hint?: string }) {
    return (
        <div className="rounded-lg border border-dashed border-gray-300 p-6 text-center text-sm dark:border-gray-700">
            <p className="font-medium">{title}</p>
            {hint && <p className="mt-1 opacity-70">{hint}</p>}
        </div>
    );
}
