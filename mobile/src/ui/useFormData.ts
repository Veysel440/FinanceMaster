import { useQuery } from "@tanstack/react-query";

/**
 * Formun başlangıç verisi. Her açılışta sunucudan alınır ve bellekte tutulmaz: az önce
 * düzeltilen kaydın eski hâli forma yazılıp yeniden kaydedilmesin.
 */
export function useFormData<T>(key: (string | number)[], load: (signal: AbortSignal) => Promise<T>) {
    return useQuery({ queryKey: ["form", ...key], queryFn: ({ signal }) => load(signal), gcTime: 0, staleTime: Infinity });
}
