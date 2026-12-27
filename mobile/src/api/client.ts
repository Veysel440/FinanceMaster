/** Sunucunun kök adresi; derleme sırasında EXPO_PUBLIC_API_URL ile verilir. */
export const SERVER_URL = (process.env.EXPO_PUBLIC_API_URL ?? "http://localhost:8000").replace(/\/+$/, "");

const TIMEOUT_MS = 20_000;

export class ApiError extends Error {
    /** HTTP durumu; sunucuya hiç ulaşılamadıysa 0. */
    readonly status: number;
    /** Sunucunun sabit hata kodu; ulaşılamadıysa "network". */
    readonly code: string | null;
    readonly errors: Record<string, string[]>;

    constructor(status: number, code: string | null, message: string, errors: Record<string, string[]> = {}) {
        super(message);
        this.name = "ApiError";
        this.status = status;
        this.code = code;
        this.errors = errors;
    }
}

let token: string | null = null;
let onExpired: () => void = () => undefined;

/** Sonraki isteklerin kimliği. `expired`, sunucu bu kimliği artık tanımadığında bir kez çağrılır. */
export function setSession(next: string | null, expired: () => void = () => undefined): void {
    token = next;
    onExpired = expired;
}

type Query = Record<string, string | number | null | undefined>;
type Options = { query?: Query; body?: unknown; idempotencyKey?: string; signal?: AbortSignal };

function queryString(query: Query = {}): string {
    const pairs = Object.entries(query).filter(([, v]) => v !== null && v !== undefined && v !== "");
    return pairs.length === 0 ? "" : `?${pairs.map(([k, v]) => `${k}=${encodeURIComponent(String(v))}`).join("&")}`;
}

/** API v1 isteği; yanıt zarfının tamamını ({ data, meta?, message? }) döndürür, hata ApiError'dır. */
export async function request<T>(method: "GET" | "POST" | "PUT" | "DELETE", path: string, options: Options = {}): Promise<T> {
    const sentWith = token;
    const abort = new AbortController();
    const cancel = () => abort.abort();
    const timer = setTimeout(cancel, TIMEOUT_MS);
    options.signal?.addEventListener("abort", cancel);

    let response: Response;
    let body: unknown;
    try {
        response = await fetch(`${SERVER_URL}/api/v1${path}${queryString(options.query)}`, {
            method,
            // Kimlik yalnızca Authorization başlığıdır; telefonun çerez kutusu kullanılmaz (ADR 0007).
            credentials: "omit",
            signal: abort.signal,
            headers: {
                Accept: "application/json",
                ...(options.body === undefined ? {} : { "Content-Type": "application/json" }),
                ...(sentWith === null ? {} : { Authorization: `Bearer ${sentWith}` }),
                ...(options.idempotencyKey === undefined ? {} : { "Idempotency-Key": options.idempotencyKey }),
            },
            body: options.body === undefined ? undefined : JSON.stringify(options.body),
        });
        body = await response.text().then((text) => {
            try {
                return JSON.parse(text) as unknown;
            } catch {
                return null; // Araya giren bir sunucunun HTML hata sayfası.
            }
        });
    } catch {
        throw new ApiError(0, "network", "");
    } finally {
        clearTimeout(timer);
        options.signal?.removeEventListener("abort", cancel);
    }

    if (response.ok && body !== null) return body as T;

    // Önceki oturumdan geç gelen yanıt yeni oturumu kapatmasın.
    if (response.status === 401 && sentWith !== null && sentWith === token) onExpired();

    const problem = (body ?? {}) as { message?: string; code?: string; errors?: Record<string, string[]> };
    throw new ApiError(response.status, problem.code ?? null, problem.message ?? "", problem.errors ?? {});
}

export async function getData<T>(path: string, query?: Query, signal?: AbortSignal): Promise<T> {
    return (await request<{ data: T }>("GET", path, { query, signal })).data;
}

type ErrorTexts = { fallback: string; network: string; tooMany: string };

/** Kullanıcıya gösterilecek ileti: ilk alan hatası, sunucunun iletisi ya da yedek metin. */
export function errorMessage(error: unknown, texts: ErrorTexts): string {
    if (!(error instanceof ApiError)) return texts.fallback;
    if (error.status === 0) return texts.network;
    if (error.status === 429) return texts.tooMany;
    // 5xx iletisi kullanıcıya bir şey anlatmaz.
    if (error.status >= 500) return texts.fallback;
    return Object.values(error.errors)[0]?.[0] ?? (error.message || texts.fallback);
}
