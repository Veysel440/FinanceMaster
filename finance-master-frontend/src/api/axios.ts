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

/** /api/* uçları için. */
const api = axios.create({ baseURL: `${API_ORIGIN}/api`, ...common });

/** Backend'in { success, data } zarfından veriyi çıkarır. */
export function unwrap<T>(response: { data: { data: T } }): T {
    return response.data.data;
}

/** Hata yanıtından kullanıcıya gösterilecek mesajı üretir. */
export function errorMessage(error: unknown, fallback: string): string {
    const e = error as AxiosError<{ message?: string; errors?: Record<string, string[]> }>;
    const errors = e.response?.data?.errors;
    if (errors) {
        const first = Object.values(errors)[0]?.[0];
        if (first) return first;
    }
    return e.response?.data?.message ?? fallback;
}

export default api;
