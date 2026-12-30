import { afterEach, test } from "node:test";
import assert from "node:assert/strict";
import { ApiError, errorMessage, getData, request, setSession } from "../src/api/client.ts";

const texts = { fallback: "yedek", network: "ağ", tooMany: "çok" };
const realFetch = globalThis.fetch;
let calls = [];

function server(status, body, headers = {}) {
    calls = [];
    globalThis.fetch = async (url, init) => {
        calls.push({ url, ...init });
        return new Response(body === null || typeof body === "string" ? body : JSON.stringify(body), { status, headers });
    };
}
const failure = (promise) => promise.then(() => assert.fail("hata bekleniyordu"), (e) => e);

afterEach(() => {
    globalThis.fetch = realFetch;
    setSession(null);
});

test("kimlik, tekrar anahtarı ve sorgu doğru gider; çerez gitmez", async () => {
    server(200, { data: [1] });
    setSession("gizli");
    assert.deepEqual(await getData("/transactions", { q: "çay & şeker", page: 2, type: undefined, category_id: null }), [1]);
    assert.equal(calls[0].url, "http://localhost:8000/api/v1/transactions?q=%C3%A7ay%20%26%20%C5%9Feker&page=2");
    assert.equal(calls[0].headers.Authorization, "Bearer gizli");
    assert.equal(calls[0].credentials, "omit");

    await request("POST", "/transactions", { body: { amount: "0.10" }, idempotencyKey: "k1" });
    assert.equal(calls[1].headers["Idempotency-Key"], "k1");
    assert.equal(calls[1].body, '{"amount":"0.10"}');
});

test("401 oturumu bir kez kapatır; eski oturumun geç yanıtı yenisini kapatmaz", async () => {
    let closed = 0;
    server(401, { message: "Oturum yok", code: "unauthenticated" });
    setSession("eski", () => (closed += 1));
    await failure(getData("/profile"));
    assert.equal(closed, 1);

    const late = failure(getData("/profile"));
    setSession("yeni", () => (closed += 1));
    await late;
    assert.equal(closed, 1);

    // Girişte yanlış şifre gibi oturumsuz istekler oturum kapatmaz.
    setSession(null, () => (closed += 1));
    await failure(request("POST", "/login", { body: {} }));
    assert.equal(closed, 1);
});

test("hata iletisi: alan hatası, ulaşılamama, sınır ve sunucu hatası", async () => {
    server(422, { message: "Geçersiz", code: "validation_failed", errors: { amount: ["Tutar gerekli."] } });
    const invalid = await failure(request("POST", "/transactions", { body: {} }));
    assert.ok(invalid instanceof ApiError);
    assert.equal(errorMessage(invalid, texts), "Tutar gerekli.");

    server(409, { message: "İşleniyor", code: "idempotency_in_progress" });
    assert.equal(errorMessage(await failure(getData("/x")), texts), "İşleniyor");

    server(429, { message: "Too Many Attempts." });
    assert.equal(errorMessage(await failure(getData("/x")), texts), "çok");

    server(500, { message: "Server Error" });
    assert.equal(errorMessage(await failure(getData("/x")), texts), "yedek");

    // Barındırma sağlayıcısının HTML sayfası JSON sanılmaz; 200 dönse bile hata sayılır.
    server(200, "<html>Bakımda</html>");
    assert.equal((await failure(getData("/x"))).status, 200);

    globalThis.fetch = async () => { throw new TypeError("Network request failed"); };
    const offline = await failure(getData("/x"));
    assert.equal(offline.status, 0);
    assert.equal(errorMessage(offline, texts), "ağ");
});

test("dosya çok parçalı gövdeyle gider: türünü ve ayracını fetch yazar", async () => {
    server(200, { data: {} });
    const body = new FormData();
    body.append("account_id", "3");
    await request("POST", "/imports/preview", { body });
    assert.equal(calls[0].body, body);
    assert.equal("Content-Type" in calls[0].headers, false);
});

test("meşgul sunucunun bekleme süresi 1–30 saniyeye çekilir; başka hatada yoktur", async () => {
    const wait = async (status, header) => {
        server(status, { message: "Meşgul" }, header === undefined ? {} : { "Retry-After": header });
        return (await failure(getData("/x"))).retryAfter;
    };
    assert.deepEqual([await wait(503, "7"), await wait(503, "900"), await wait(503, "0"), await wait(503), await wait(503, "Wed, 21 Oct 2026 07:28:00 GMT"), await wait(500, "7")], [7, 30, 5, 5, 5, null]);
});

test("gövdesiz 204 başarıdır: silme isteği hata göstermez", async () => {
    server(204, null);
    assert.equal(await request("DELETE", "/import-templates/3"), null);
});

test("indirilen dosya olduğu gibi döner; yarıda kesilen ya da reddedilen indirme hatadır", async () => {
    const file = '{\n  "tutar": "1250.50",\n  "id": 3\n}\n';
    server(200, file);
    assert.equal(await request("POST", "/profile/export", { body: { password: "x" }, file: "text" }), file);

    server(200, file.slice(0, 20));
    assert.equal((await failure(request("POST", "/profile/export", { file: "text" }))).status, 200);

    server(422, { message: "Geçersiz", errors: { password: ["Mevcut şifre yanlış."] } });
    assert.equal(errorMessage(await failure(request("POST", "/profile/export", { file: "text" })), texts), "Mevcut şifre yanlış.");
});

test("işlem dosyası bayt olarak döner; reddedilirse sunucunun iletisi okunur", async () => {
    // xlsx sıkıştırılmış bir dosyadır: metne çevrilirse bozulur.
    const bytes = new Uint8Array([0x50, 0x4b, 3, 4, 0xff, 0xfe, 0, 0x80]);
    globalThis.fetch = async () => new Response(bytes, { status: 200 });
    assert.deepEqual(await request("GET", "/transactions/export", { file: "bytes" }), bytes);

    server(422, { message: "Çok fazla işlem var." });
    assert.equal(errorMessage(await failure(request("GET", "/transactions/export", { file: "bytes" })), texts), "Çok fazla işlem var.");
});
