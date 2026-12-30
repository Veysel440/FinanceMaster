/** Sunucunun kök adresi; derleme sırasında EXPO_PUBLIC_API_URL ile verilir. */
export const SERVER_URL = (process.env.EXPO_PUBLIC_API_URL ?? "http://localhost:8000").replace(/\/+$/, "");

const TIMEOUT_MS = 20_000;
/** Dosya yavaş bağlantıda uzun gider ya da gelir, PDF'in okunması da sürer. */
const UPLOAD_TIMEOUT_MS = 120_000;

export class ApiError extends Error {
    /** HTTP durumu; sunucuya hiç ulaşılamadıysa 0. */
    readonly status: number;
    /** Sunucunun sabit hata kodu; ulaşılamadıysa "network". */
    readonly code: string | null;
    readonly errors: Record<string, string[]>;
    /** Sunucu geçici olarak meşgulse (503) kaç saniye sonra yeniden denenmeli; değilse null. */
    readonly retryAfter: number | null;

    constructor(status: number, code: string | null, message: string, errors: Record<string, string[]> = {}, retryAfter: number | null = null) {
        super(message);
        this.name = "ApiError";
        this.status = status;
        this.code = code;
        this.errors = errors;
        this.retryAfter = retryAfter;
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
type Options = { query?: Query; body?: unknown; idempotencyKey?: string; signal?: AbortSignal; /** Yanıt dosyadır: "text" gövdeyi çözmeden metin olarak, "bytes" bayt olarak döndürür. */ file?: "text" | "bytes" };

function queryString(query: Query = {}): string {
    const pairs = Object.entries(query).filter(([, v]) => v !== null && v !== undefined && v !== "");
    return pairs.length === 0 ? "" : `?${pairs.map(([k, v]) => `${k}=${encodeURIComponent(String(v))}`).join("&")}`;
}

/** API v1 isteği; yanıt zarfının tamamını ({ data, meta?, message? }) döndürür, hata ApiError'dır. */
export async function request<T>(method: "GET" | "POST" | "PUT" | "DELETE", path: string, options: Options = {}): Promise<T> {
    const sentWith = token;
    const abort = new AbortController();
    const cancel = () => abort.abort();
    const upload = options.body instanceof FormData;
    const timer = setTimeout(cancel, upload || options.file ? UPLOAD_TIMEOUT_MS : TIMEOUT_MS);
    options.signal?.addEventListener("abort", cancel);

    let response: Response;
    let body: unknown;
    let text = "";
    try {
        response = await fetch(`${SERVER_URL}/api/v1${path}${queryString(options.query)}`, {
            method,
            // Kimlik yalnızca Authorization başlığıdır; telefonun çerez kutusu kullanılmaz (ADR 0007).
            credentials: "omit",
            signal: abort.signal,
            headers: {
                Accept: "application/json",
                // Dosyalı gövdenin türünü ve ayracını fetch kendisi yazar.
                ...(options.body === undefined || upload ? {} : { "Content-Type": "application/json" }),
                ...(sentWith === null ? {} : { Authorization: `Bearer ${sentWith}` }),
                ...(options.idempotencyKey === undefined ? {} : { "Idempotency-Key": options.idempotencyKey }),
            },
            body: options.body === undefined ? undefined : upload ? (options.body as FormData) : JSON.stringify(options.body),
        });
        if (response.ok && options.file === "bytes") return new Uint8Array(await response.arrayBuffer()) as T;
        text = await response.text();
        try {
            body = JSON.parse(text);
        } catch {
            body = null; // Araya giren bir sunucunun HTML hata sayfası ya da yarıda kesilmiş dosya.
        }
    } catch {
        throw new ApiError(0, "network", "");
    } finally {
        clearTimeout(timer);
        options.signal?.removeEventListener("abort", cancel);
    }

    // 204'ün gövdesi yoktur; başka bir başarıda gövdenin okunamaması hatadır.
    if (response.status === 204 || (response.ok && body !== null)) return (options.file ? text : body) as T;

    // Önceki oturumdan geç gelen yanıt yeni oturumu kapatmasın.
    if (response.status === 401 && sentWith !== null && sentWith === token) onExpired();

    const problem = (body ?? {}) as { message?: string; code?: string; errors?: Record<string, string[]> };
    throw new ApiError(response.status, problem.code ?? null, problem.message ?? "", problem.errors ?? {}, response.status === 503 ? waitSeconds(response.headers.get("Retry-After")) : null);
}

/** Retry-After başlığı 1–30 saniye arasına çekilir; okunamıyorsa 5. */
function waitSeconds(header: string | null): number {
    const seconds = Number(header);
    return Number.isFinite(seconds) && seconds > 0 ? Math.min(30, Math.max(1, Math.round(seconds))) : 5;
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
