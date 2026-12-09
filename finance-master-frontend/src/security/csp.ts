/**
 * İçerik Güvenliği Politikası (CSP).
 *
 * Her sayfa isteğinde yeni bir nonce üretilir; tarayıcı yalnızca bu nonce'u
 * taşıyan betikleri (ve onların yüklediklerini: 'strict-dynamic') çalıştırır.
 * Sayfaya bir yolla HTML/betik sızsa bile nonce'u bilmediği için çalışmaz.
 *
 * Bu dosya bilerek bağımlılıksızdır: proxy.ts kullanır, scripts/csp.test.mjs
 * doğrudan Node ile test eder.
 */

export type CspOptions = {
    /** Bu isteğe özel, tahmin edilemez değer (createNonce). */
    nonce: string;
    /** Geliştirme: React hata ayıklaması eval kullanır. */
    dev: boolean;
    /** API başka bir kökendeyse (yerel geliştirme) o köken; aynı kökende boş. */
    apiOrigin?: string | null;
};

/** 128 bit rastgelelik, base64. Web Crypto: Node ve Edge'de aynı çalışır. */
export function createNonce(): string {
    const bytes = new Uint8Array(16);
    crypto.getRandomValues(bytes);
    let binary = "";
    for (const byte of bytes) binary += String.fromCharCode(byte);
    return btoa(binary);
}

/**
 * Yapılandırmadan gelen API adresini güvenli bir CSP kaynağına çevirir:
 * yalnızca http/https, yalnızca köken (yol, sorgu, kimlik bilgisi atılır).
 * Geçersiz ya da boş değer null döner; politika o zaman yalnızca 'self' olur.
 */
export function normalizeOrigin(value: string | null | undefined): string | null {
    const raw = (value ?? "").trim();
    if (raw === "") return null;
    try {
        const url = new URL(raw);
        if (url.protocol !== "http:" && url.protocol !== "https:") return null;
        return url.origin;
    } catch {
        return null;
    }
}

const NONCE_PATTERN = /^[A-Za-z0-9+/]{16,}={0,2}$/;

export function buildCsp({ nonce, dev, apiOrigin }: CspOptions): string {
    // Nonce başlığa olduğu gibi yazılır; biçimi bozuk bir değer yönerge
    // enjeksiyonuna (";" ile yeni kural) yol açmasın.
    if (!NONCE_PATTERN.test(nonce)) {
        throw new Error("Geçersiz CSP nonce değeri.");
    }

    const api = normalizeOrigin(apiOrigin);
    const withApi = (...sources: string[]) => (api ? [...sources, api] : sources).join(" ");

    const directives: Record<string, string> = {
        "default-src": "'self'",
        "script-src": [`'self'`, `'nonce-${nonce}'`, `'strict-dynamic'`, ...(dev ? [`'unsafe-eval'`] : [])].join(" "),
        // Stil özellikleri (style="...") React ve grafik kitaplığı tarafından
        // sunucuda yazılır; nonce bunları kapsamaz. Stil enjeksiyonu betik
        // çalıştıramaz, bu yüzden burada 'unsafe-inline' bilinçli bir ödündür.
        "style-src": "'self' 'unsafe-inline'",
        // data: 2FA karekodu. blob: yok: indirme bağlantıları (createObjectURL)
        // resim değildir, img-src'ye girmez.
        "img-src": withApi("'self'", "data:"),
        "font-src": "'self'",
        "connect-src": withApi("'self'"),
        "object-src": "'none'",
        "base-uri": "'none'",
        "form-action": "'self'",
        "frame-ancestors": "'none'",
        "frame-src": "'none'",
        "worker-src": "'self'",
        "manifest-src": "'self'",
    };

    return Object.entries(directives)
        .map(([name, value]) => `${name} ${value}`)
        .join("; ");
}
