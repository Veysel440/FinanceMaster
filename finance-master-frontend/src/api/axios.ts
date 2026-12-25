import axios, { AxiosError } from "axios";

/**
 * Sanctum SPA kimlik doğrulaması: oturum HttpOnly cookie'de tutulur,
 * CSRF koruması XSRF-TOKEN cookie'si ile sağlanır. Token JS tarafında
 * hiç saklanmaz.
 */
export const API_ORIGIN = process.env.NEXT_PUBLIC_API_ORIGIN ?? "http://localhost:8000";

const common = {
    withCredentials: true,
    withXSRFToken: true,
    headers: { Accept: "application/json" },
};

/** /sanctum/csrf-cookie gibi /api dışındaki uçlar için. */
export const authClient = axios.create({ baseURL: API_ORIGIN, ...common });

/** API v1 uçları için. */
export const API_BASE = `${API_ORIGIN}/api/v1`;
const api = axios.create({ baseURL: API_BASE, ...common });

/** v1 yanıt zarfından ({ data, meta?, message? }) veriyi çıkarır. */
export function unwrap<T>(response: { data: { data: T } }): T {
    return response.data.data;
}

/**
 * Para hareketi yaratan isteklerin (işlem, transfer, hesap) tekrar anahtarı.
 * Aynı form gönderimi ağ hatasından sonra yeniden denenirse aynı anahtar
 * kullanılır ve sunucu kaydı ikinci kez oluşturmaz; başarıdan sonra yenilenir.
 */
export function newIdempotencyKey(): string {
    return typeof crypto !== "undefined" && "randomUUID" in crypto
        ? crypto.randomUUID()
        : `${Date.now().toString(36)}-${Math.random().toString(36).slice(2)}`;
}

export const idempotent = (key: string) => ({ headers: { "Idempotency-Key": key } });

/** v1 hata zarfı: her hata bu biçimde döner. */
export type ApiError = {
    message: string;
    code: string;
    errors?: Record<string, string[]>;
    request_id?: string;
};

/** Hata yanıtından kullanıcıya gösterilecek mesajı üretir. */
export function errorMessage(error: unknown, fallback: string): string {
    const e = error as AxiosError<ApiError>;
    const errors = e.response?.data?.errors;
    if (errors) {
        const first = Object.values(errors)[0]?.[0];
        if (first) return first;
    }
    return e.response?.data?.message ?? fallback;
}

/** Liste kalemlerinden birinde bu alanın hatası var mı (ör. `items.0.as_of`)? */
export function hasFieldError(error: unknown, field: string): boolean {
    return Object.keys((error as AxiosError<ApiError>).response?.data?.errors ?? {}).some((key) => key.endsWith(`.${field}`));
}

/** Hatanın makine için sabit kodu (ör. `import_stale`); yoksa null. */
export function errorCode(error: unknown): string | null {
    return (error as AxiosError<ApiError>).response?.data?.code ?? null;
}

/**
 * Sunucu geçici olarak meşgulse (503) kaç saniye sonra yeniden denenmeli:
 * `Retry-After` başlığı okunabiliyorsa o, değilse varsayılan. 1–30 sn ile
 * sınırlı. 503 değilse null.
 */
export function retryAfterSeconds(error: unknown, fallback = 5): number | null {
    const e = error as AxiosError;
    if (e.response?.status !== 503) return null;
    const header = Number(e.response.headers?.["retry-after"]);
    const seconds = Number.isFinite(header) && header > 0 ? header : fallback;
    return Math.min(30, Math.max(1, Math.round(seconds)));
}

export default api;
