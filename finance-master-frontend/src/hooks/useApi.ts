"use client";

import { keepPreviousData, useQuery, useQueryClient, type QueryKey } from "@tanstack/react-query";
import { useTranslations } from "next-intl";

/**
 * Önbellek grupları. Para hareketini etkileyen her yazma işleminden sonra
 * "ledger" geçersiz kılınır; hesaplar, işlemler, bütçeler ve raporlar birlikte
 * tazelenir.
 */
export type CacheGroup = "ledger" | "categories" | "goals" | "notifications";

/**
 * TanStack Query üzerine ince katman: yükleniyor / hata / veri durumlarını
 * sayfaların beklediği biçimde verir. Hata durumunda veri 0 ya da boş
 * gösterilmez; sayfa ErrorState çizer.
 *
 * `loading` yalnızca ilk yüklemede doğrudur; arka planda tazelenirken eski veri
 * ekranda kalır (`fetching`).
 */
export function useApi<T>(key: QueryKey, fetcher: () => Promise<T>, options: { keepPrevious?: boolean } = {}) {
    const client = useQueryClient();
    const t = useTranslations("common.state");
    const query = useQuery({
        queryKey: key,
        queryFn: fetcher,
        placeholderData: options.keepPrevious ? keepPreviousData : undefined,
    });

    return {
        data: query.data ?? null,
        loading: query.isPending,
        fetching: query.isFetching,
        error: query.isError ? t("loadFailed") : null,
        reload: async () => {
            await query.refetch();
        },
        setData: (updater: (prev: T | undefined) => T | undefined) => client.setQueryData<T>(key, updater),
    };
}

/** Verilen grupların önbelleğini geçersiz kılar; etkin sorgular yeniden çekilir. */
export function useInvalidate() {
    const client = useQueryClient();
    return (...groups: CacheGroup[]) => Promise.all(groups.map((g) => client.invalidateQueries({ queryKey: [g] })));
}
