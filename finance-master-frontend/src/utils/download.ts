import type { AxiosError } from "axios";
import { errorMessage, type ApiError } from "@/api/axios";

/** Bellekteki dosyayı indirir ve bağlantısını hemen bırakır. */
export function saveBlob(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

/** responseType "blob" ile hata gövdesi de Blob gelir; zarftan mesaj çıkarılır. */
export async function blobErrorMessage(err: unknown, fallback: string): Promise<string> {
    const data = (err as AxiosError<unknown>).response?.data;
    if (data instanceof Blob) {
        try {
            const parsed = JSON.parse(await data.text()) as ApiError;
            const first = parsed.errors ? Object.values(parsed.errors)[0]?.[0] : undefined;
            return first ?? parsed.message ?? fallback;
        } catch {
            return fallback;
        }
    }
    return errorMessage(err, fallback);
}
