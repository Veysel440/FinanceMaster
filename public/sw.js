"use strict";

/*
 * Service worker (ADR 0021). Tek işi Android'in paylaş menüsünden gelen
 * POST paylas isteğini karşılamaktır:
 *
 * - Metin IndexedDB'ye yazılır, sayfa sms?paylasim=1 adresine yönlendirilir.
 *   Metin adres çubuğuna, geçmişe ya da sunucuya gitmez.
 * - Başka hiçbir isteğe dokunmaz ve önbellek tutmaz: finans verisi tarayıcıda
 *   saklanmaz, eski sürüm takılı kalmaz.
 * - Adresler bu dosyanın konumuna görelidir; kökte de alt dizinde de çalışır.
 *
 * Derlemeden geçmez (kapsamı için kökte durmalı). Veritabanı adları ve sınır
 * resources/js/share-inbox.js ile aynıdır; PwaTest ikisini karşılaştırır.
 */
const DB = "financemaster-share";
const STORE = "inbox";
const KEY = "latest";
const MAX = 50200;
const ACTION = new URL("paylas", self.location.href);
const TARGET = new URL("sms?paylasim=1", self.location.href);

self.addEventListener("install", () => self.skipWaiting());
self.addEventListener("activate", (event) => event.waitUntil(self.clients.claim()));

self.addEventListener("fetch", (event) => {
    const request = event.request;
    if (request.method !== "POST") return;
    const url = new URL(request.url);
    if (url.origin !== ACTION.origin || url.pathname !== ACTION.pathname) return;
    event.respondWith(receive(request));
});

async function receive(request) {
    try {
        const form = await request.formData();
        const text = pick(form.get("text")) || pick(form.get("title"));
        if (text) await save({ text: text.slice(0, MAX), at: Date.now() });
    } catch {
        // Okunamayan paylaşım: boş SMS sayfası açılır, kullanıcı yapıştırır.
    }
    return Response.redirect(TARGET.href, 303);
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
            tx.onabort = () => { db.close(); reject(tx.error); };
        };
    });
}
