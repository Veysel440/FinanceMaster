import { useCallback, useEffect, useState } from "react";

/**
 * Basit veri yükleme hook'u: yükleniyor / hata / veri durumlarını ayrı tutar.
 * Hata durumunda veri 0 veya boş gösterilmez; sayfa ErrorState çizer.
 */
export function useApi<T>(fetcher: () => Promise<T>, deps: unknown[] = []) {
    const [data, setData] = useState<T | null>(null);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState<string | null>(null);

    // eslint-disable-next-line react-hooks/exhaustive-deps
    const load = useCallback(fetcher, deps);

    const reload = useCallback(async () => {
        setLoading(true);
        setError(null);
        try {
            setData(await load());
        } catch {
            setError("Veriler alınamadı. Bağlantını kontrol edip tekrar dene.");
        } finally {
            setLoading(false);
        }
    }, [load]);

    useEffect(() => {
        reload();
    }, [reload]);

    return { data, setData, loading, error, reload };
}
