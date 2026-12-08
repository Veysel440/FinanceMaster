// SMS paylaşımı (ADR 0021): SMS bölme, paylaşım kaydının tazeliği ve service
// worker'ın yalnızca POST /paylas isteğine dokunduğu.
import { test } from "node:test";
import assert from "node:assert/strict";
import { SHARE_MAX_CHARS, SHARE_TTL_MS, isFresh, splitMessages } from "../src/utils/shareInbox.ts";
import { SERVICE_WORKER_SOURCE, SHARE_ACTION } from "../src/pwa/serviceWorker.ts";

const ORIGIN = "https://finans.example";

test("SMS'ler boş satırla ayrılır; tek satır sonu SMS'i bölmez", () => {
    const text = "Kartinizla 100 TL\nharcama yapildi\n\n  \r\n\r\nHesabiniza 50 TL geldi\n\n\n";
    assert.deepEqual(splitMessages(text), ["Kartinizla 100 TL\nharcama yapildi", "Hesabiniza 50 TL geldi"]);
    assert.deepEqual(splitMessages("   \n\n  "), []);
});

test("paylaşım kaydı yalnızca 10 dakika geçerli ve biçimi doğru olmalı", () => {
    const now = 1_000_000_000;
    assert.equal(isFresh({ text: "a", at: now }, now), true);
    assert.equal(isFresh({ text: "a", at: now - SHARE_TTL_MS }, now), true);
    assert.equal(isFresh({ text: "a", at: now - SHARE_TTL_MS - 1 }, now), false);
    // Gelecek zamanlı kayıt (saat oynatma) kabul edilmez.
    assert.equal(isFresh({ text: "a", at: now + 1 }, now), false);
    assert.equal(isFresh(undefined, now), false);
    assert.equal(isFresh({ text: 42, at: now }, now), false);
    assert.equal(isFresh({ text: "a", at: "now" }, now), false);
});

/** Service worker'ı sahte bir küresel ortamda çalıştırır. */
function loadWorker() {
    const listeners = {};
    const saved = [];
    const touched = [];
    const indexedDB = {
        open() {
            const request = {};
            queueMicrotask(() => {
                const store = { put: (value, key) => saved.push({ key, value }) };
                const tx = { objectStore: () => store };
                request.result = { transaction: () => tx, createObjectStore: () => store, close() {} };
                request.onsuccess();
                queueMicrotask(() => tx.oncomplete());
            });
            return request;
        },
    };
    const self = {
        location: new URL(ORIGIN),
        clients: { claim: async () => undefined },
        skipWaiting: () => undefined,
        addEventListener: (type, handler) => { listeners[type] = handler; },
    };
    // Önbellek ya da ağ kullanımı test edilir: dokunulursa kaydedilir.
    const caches = new Proxy({}, { get: (_t, name) => { touched.push(`caches.${String(name)}`); return () => undefined; } });
    const fetch = () => { touched.push("fetch"); return Promise.reject(new Error("ağ yok")); };
    new Function("self", "indexedDB", "caches", "fetch", "Response", "URL", SERVICE_WORKER_SOURCE)(
        self, indexedDB, caches, fetch, Response, URL,
    );
    return { listeners, saved, touched };
}

function dispatch(listeners, request) {
    let responded = null;
    listeners.fetch({ request, respondWith: (promise) => { responded = promise; } });
    return responded;
}

function share(fields, url = ORIGIN + SHARE_ACTION) {
    const body = new FormData();
    for (const [key, value] of Object.entries(fields)) body.append(key, value);
    return new Request(url, { method: "POST", body });
}

test("service worker yalnızca aynı kökenden POST /paylas isteğini karşılar", () => {
    const { listeners, touched } = loadWorker();
    assert.equal(dispatch(listeners, new Request(ORIGIN + "/sms")), null);
    assert.equal(dispatch(listeners, new Request(ORIGIN + SHARE_ACTION)), null, "GET dokunulmaz");
    assert.equal(dispatch(listeners, share({ text: "x" }, ORIGIN + "/api/v1/sms/commit")), null);
    assert.equal(dispatch(listeners, share({ text: "x" }, ORIGIN + SHARE_ACTION + "/alt")), null);
    assert.equal(dispatch(listeners, share({ text: "x" }, "https://baska.example" + SHARE_ACTION)), null);
    assert.deepEqual(touched, []);
});

test("paylaşılan metin kaydedilir, adrese yazılmaz ve 303 ile /sms'e dönülür", async () => {
    const { listeners, saved, touched } = loadWorker();
    const secret = "Kartinizla 1.250,00 TL harcama";
    const response = await dispatch(listeners, share({ title: "Banka", text: secret }));
    assert.equal(response.status, 303);
    assert.equal(response.headers.get("location"), `${ORIGIN}/sms?shared=1`);
    assert.equal(saved.length, 1);
    assert.equal(saved[0].value.text, secret);
    assert.equal(typeof saved[0].value.at, "number");
    assert.deepEqual(touched, [], "önbellek ve ağ kullanılmaz");
});

test("metin yoksa başlık alınır; çok uzun metin kırpılır; boş paylaşım kaydedilmez", async () => {
    const { listeners, saved } = loadWorker();
    await dispatch(listeners, share({ title: "Yalnızca başlık", text: "  " }));
    await dispatch(listeners, share({ text: "a".repeat(SHARE_MAX_CHARS + 500) }));
    const empty = await dispatch(listeners, share({ text: "" }));
    assert.equal(empty.status, 303);
    assert.equal(saved.length, 2);
    assert.equal(saved[0].value.text, "Yalnızca başlık");
    assert.equal(saved[1].value.text.length, SHARE_MAX_CHARS);
});

test("okunamayan gövde de güvenle /sms'e yönlenir", async () => {
    const { listeners, saved } = loadWorker();
    const broken = new Request(ORIGIN + SHARE_ACTION, { method: "POST", body: "bozuk", headers: { "content-type": "multipart/form-data; boundary=yok" } });
    const response = await dispatch(listeners, broken);
    assert.equal(response.status, 303);
    assert.equal(saved.length, 0);
});

test("service worker kaynağı önbellek ve ağ API'si içermez", () => {
    assert.doesNotMatch(SERVICE_WORKER_SOURCE, /caches\.|fetch\(|importScripts|eval\(/);
});
