import { SHARE_DB, SHARE_KEY, SHARE_MAX_CHARS, SHARE_STORE } from "../utils/shareInbox.ts";

/** Paylaşım hedefinin adresi (manifest `share_target.action`). */
export const SHARE_ACTION = "/paylas";

/**
 * Service worker (ADR 0021). Tek işi Android'in paylaş menüsünden gelen
 * POST /paylas isteğini karşılamaktır:
 *
 * - Metin IndexedDB'ye yazılır, sayfa /sms?shared=1'e yönlendirilir (303).
 *   Metin adres çubuğuna, geçmişe ya da sunucuya gitmez.
 * - Başka hiçbir isteğe dokunmaz; önbellek (Cache Storage) kullanmaz. Finans
 *   verisi tarayıcıda saklanmaz, eski sürüm takılı kalmaz.
 * - Başka bir site bu adrese form gönderse bile en fazla önizleme kutusu
 *   dolar; kayıt için oturum ve kullanıcının onayı gerekir.
 */
export const SERVICE_WORKER_SOURCE = `"use strict";
const DB = ${JSON.stringify(SHARE_DB)};
const STORE = ${JSON.stringify(SHARE_STORE)};
const KEY = ${JSON.stringify(SHARE_KEY)};
const MAX = ${SHARE_MAX_CHARS};
const ACTION = ${JSON.stringify(SHARE_ACTION)};

self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) => event.waitUntil(self.clients.claim()));

self.addEventListener("fetch", (event) => {
    const request = event.request;
    if (request.method !== "POST") return;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || url.pathname !== ACTION) return;
    event.respondWith(receive(request));
});

async function receive(request) {
    try {
        const form = await request.formData();
        const text = pick(form.get("text")) || pick(form.get("title"));
        if (text) await save({ text: text.slice(0, MAX), at: Date.now() });
    } catch (error) {
        // Okunamayan paylaşım: boş önizleme açılır.
    }
    return Response.redirect(new URL("/sms?shared=1", self.location.origin).href, 303);
}

function pick(value) {
    return typeof value === "string" && value.trim() !== "" ? value : "";
}

function save(entry) {
    return new Promise((resolve, reject) => {
        const open = indexedDB.open(DB, 1);
        open.onupgradeneeded = () => open.result.createObjectStore(STORE);
        open.onerror = () => reject(open.error);
        open.onsuccess = () => {
            const db = open.result;
            const tx = db.transaction(STORE, "readwrite");
            tx.objectStore(STORE).put(entry, KEY);
            tx.oncomplete = () => { db.close(); resolve(); };
            tx.onerror = () => { db.close(); reject(tx.error); };
        };
    });
}
`;
