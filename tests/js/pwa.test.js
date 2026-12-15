import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';
import { isFresh, readInbox, SHARE_DB, SHARE_KEY, SHARE_MAX_CHARS, SHARE_STORE, SHARE_TTL_MS } from '../../resources/js/share-inbox.js';

const SOURCE = readFileSync(new URL('../../public/sw.js', import.meta.url), 'utf8');

/** IndexedDB'nin burada kullanılan kısmı: tek veritabanı, tek depo. */
function fakeIndexedDB(databases = new Map()) {
    const later = (fn) => queueMicrotask(fn);
    return {
        databases,
        open(name) {
            const request = {};
            later(() => {
                let stores = databases.get(name);
                let aborted = false;
                const db = {
                    createObjectStore: (store) => stores.set(store, new Map()),
                    close() {},
                    transaction(store) {
                        const tx = {
                            objectStore: () => ({
                                put: (value, key) => stores.get(store).set(key, value),
                                delete: (key) => stores.get(store).delete(key),
                                get(key) {
                                    const get = {};
                                    later(() => { get.result = stores.get(store).get(key); get.onsuccess(); });
                                    return get;
                                },
                            }),
                        };
                        later(() => later(() => later(() => tx.oncomplete())));
                        return tx;
                    },
                };
                request.result = db;
                if (!stores) {
                    stores = new Map();
                    request.transaction = { abort: () => { aborted = true; } };
                    request.onupgradeneeded();
                    if (aborted) return request.onerror({});
                    databases.set(name, stores);
                }
                request.onsuccess();
            });
            return request;
        },
    };
}

function worker(location, indexedDB) {
    const handlers = {};
    const self = { location: new URL(location), addEventListener: (type, fn) => { handlers[type] = fn; } };
    vm.runInNewContext(SOURCE, {
        self, indexedDB, URL, Date,
        Response: { redirect: (url, status) => ({ url, status }) },
    });
    return (request) => {
        let response = null;
        handlers.fetch({ request, respondWith: (value) => { response = value; } });
        return response;
    };
}

const share = (url, fields) => ({ method: 'POST', url, formData: async () => new Map(Object.entries(fields)) });

test('paylaşılan metin kutuya yazılır, bir kez okunur ve adrese girmez', async () => {
    const idb = fakeIndexedDB();
    const send = worker('https://ornek.test/finans/sw.js', idb);

    const response = await send(share('https://ornek.test/finans/paylas', { text: 'MIGROS 12,50 TL' }));
    assert.deepEqual({ ...response }, { url: 'https://ornek.test/finans/sms?paylasim=1', status: 303 });

    assert.equal(await readInbox({ take: true, factory: idb }), 'MIGROS 12,50 TL');
    assert.equal(await readInbox({ take: true, factory: idb }), null);
});

test('başka isteklere dokunulmaz', () => {
    const send = worker('https://ornek.test/finans/sw.js', fakeIndexedDB());
    assert.equal(send({ method: 'GET', url: 'https://ornek.test/finans/paylas' }), null);
    assert.equal(send(share('https://ornek.test/finans/login', {})), null);
    assert.equal(send(share('https://ornek.test/paylas', {})), null);
    assert.equal(send(share('https://baska.test/finans/paylas', {})), null);
});

test('metin yoksa başlık alınır, uzun metin kesilir, bozuk gövde yine yönlendirir', async () => {
    const idb = fakeIndexedDB();
    const send = worker('https://ornek.test/sw.js', idb);
    await send(share('https://ornek.test/paylas', { text: '  ', title: 'başlık' }));
    assert.equal(await readInbox({ take: true, factory: idb }), 'başlık');
    await send(share('https://ornek.test/paylas', { text: 'a'.repeat(SHARE_MAX_CHARS + 5) }));
    assert.equal(idb.databases.get(SHARE_DB).get(SHARE_STORE).get(SHARE_KEY).text.length, SHARE_MAX_CHARS);

    const broken = await send({ method: 'POST', url: 'https://ornek.test/paylas', formData: () => Promise.reject(new Error('x')) });
    assert.equal(broken.status, 303);
});

test('süresi dolan metin verilmez; her sayfa açılışında silinir, taze metin kalır', async () => {
    const idb = fakeIndexedDB();
    await worker('https://ornek.test/sw.js', idb)(share('https://ornek.test/paylas', { text: 'sms' }));
    const store = idb.databases.get(SHARE_DB).get(SHARE_STORE);

    assert.equal(await readInbox({ take: false, factory: idb }), null);
    assert.equal(store.size, 1);
    assert.equal(await readInbox({ take: false, factory: idb, now: Date.now() + SHARE_TTL_MS + 1000 }), null);
    assert.equal(store.size, 0);

    await worker('https://ornek.test/sw.js', idb)(share('https://ornek.test/paylas', { text: 'eski' }));
    assert.equal(await readInbox({ take: true, factory: idb, now: Date.now() + SHARE_TTL_MS + 1000 }), null);
    assert.equal(store.size, 0);

    assert.equal(isFresh({ text: 'a', at: 100 }, 50), false);
    assert.equal(isFresh({ text: 'a', at: 0 }, SHARE_TTL_MS + 1), false);
    assert.equal(isFresh({ text: 5, at: 0 }, 1), false);
    assert.equal(isFresh(undefined, 1), false);
});

test('hiç paylaşım yapılmadıysa veritabanı yaratılmaz', async () => {
    const idb = fakeIndexedDB();
    assert.equal(await readInbox({ take: false, factory: idb }), null);
    assert.equal(idb.databases.size, 0);
    assert.equal(await readInbox({ take: true, factory: undefined }), null);
});
