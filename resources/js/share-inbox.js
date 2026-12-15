// Paylaş menüsünden gelen SMS metninin tarayıcı içi kutusu (ADR 0021).
// Yazan taraf public/sw.js; adlar ve sınır orada da aynıdır (PwaTest).
export const SHARE_DB = 'financemaster-share';
export const SHARE_STORE = 'inbox';
export const SHARE_KEY = 'latest';
export const SHARE_MAX_CHARS = 50200;
export const SHARE_TTL_MS = 10 * 60 * 1000;

/** Metin, 10 dakikadan eski değilse ve saat geri alınmamışsa geçerlidir. */
export function isFresh(entry, now) {
    return Boolean(entry) && typeof entry.text === 'string' && typeof entry.at === 'number'
        && now - entry.at >= 0 && now - entry.at <= SHARE_TTL_MS;
}

/** Kutu hiç açılmadıysa veritabanı yaratmaz, null döner. */
function open(factory) {
    return new Promise((resolve) => {
        const request = factory.open(SHARE_DB, 1);
        request.onupgradeneeded = () => request.transaction.abort();
        request.onsuccess = () => resolve(request.result);
        request.onerror = (event) => {
            event.preventDefault?.();
            resolve(null);
        };
    });
}

/**
 * Kutuyu tek işlemde okur. `take` ise metni siler ve döner (iki sekme aynı
 * metni alamaz); değilse yalnızca süresi dolmuş metni siler, null döner.
 */
export async function readInbox({ take, now = Date.now(), factory = globalThis.indexedDB }) {
    if (!factory) return null;
    const db = await open(factory);
    if (!db) return null;
    try {
        return await new Promise((resolve, reject) => {
            let text = null;
            const tx = db.transaction(SHARE_STORE, 'readwrite');
            const store = tx.objectStore(SHARE_STORE);
            const get = store.get(SHARE_KEY);
            get.onsuccess = () => {
                const entry = get.result;
                if (entry === undefined) return;
                const fresh = isFresh(entry, now);
                if (take || !fresh) store.delete(SHARE_KEY);
                if (take && fresh) text = entry.text.slice(0, SHARE_MAX_CHARS);
            };
            // Silme kesinleşmeden metin verilmez.
            tx.oncomplete = () => resolve(text);
            tx.onabort = () => reject(tx.error);
        });
    } finally {
        db.close();
    }
}
