/**
 * Paylaş menüsünden gelen SMS metni için tarayıcı içi gelen kutusu (ADR 0021).
 *
 * Android'de "Paylaş → FinanceMaster" metni POST ile gönderir. Service worker
 * (/sw.js) isteği yakalar, metni burada okunacak IndexedDB kaydına yazar ve
 * /sms?shared=1 adresine yönlendirir. Böylece metin adres çubuğuna, tarayıcı
 * geçmişine ya da sunucu kayıtlarına düşmez. Kayıt bir kez okunur ve silinir;
 * 10 dakikadan eskisi kullanılmaz.
 *
 * Veritabanı ve kayıt adları service worker ile aynı olmalıdır.
 */
export const SHARE_DB = "financemaster-share";
export const SHARE_STORE = "inbox";
export const SHARE_KEY = "latest";
export const SHARE_TTL_MS = 10 * 60 * 1000;
/** Paylaşılan metnin en fazla uzunluğu (50 SMS × 1000 karakter ve ayraçlar). */
export const SHARE_MAX_CHARS = 52_000;

type Entry = { text: string; at: number };

function open(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(SHARE_DB, 1);
        request.onupgradeneeded = () => request.result.createObjectStore(SHARE_STORE);
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

/** Paylaşılan metni bir kez okur ve siler; yoksa ya da eskiyse null. */
export async function takeSharedText(now = Date.now()): Promise<string | null> {
    if (typeof indexedDB === "undefined") return null;
    const db = await open();
    try {
        return await new Promise<string | null>((resolve, reject) => {
            const tx = db.transaction(SHARE_STORE, "readwrite");
            const store = tx.objectStore(SHARE_STORE);
            const get = store.get(SHARE_KEY);
            get.onsuccess = () => {
                store.delete(SHARE_KEY);
                const entry = get.result as Entry | undefined;
                resolve(isFresh(entry, now) ? entry.text.slice(0, SHARE_MAX_CHARS) : null);
            };
            get.onerror = () => reject(get.error);
        });
    } finally {
        db.close();
    }
}

export function isFresh(entry: Entry | undefined, now: number): entry is Entry {
    return !!entry && typeof entry.text === "string" && typeof entry.at === "number" && now - entry.at >= 0 && now - entry.at <= SHARE_TTL_MS;
}

/** Yapıştırılan metni SMS'lere böler: boş satır ayrı SMS demektir. */
export function splitMessages(text: string): string[] {
    return text
        .split(/\r?\n[ \t]*\r?\n/)
        .map((part) => part.trim())
        .filter((part) => part.length > 0);
}
