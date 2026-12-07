// CSP üreticisinin birim testleri: node --test scripts/
// (Node 22.18+ TypeScript türlerini kendisi ayıklar; ek paket gerekmez.)
import { test } from "node:test";
import assert from "node:assert/strict";
import { buildCsp, createNonce, normalizeOrigin } from "../src/security/csp.ts";

/** "a b; c d" → { a: ["b"], c: ["d"] } */
function parse(policy) {
    return Object.fromEntries(
        policy.split(";").map((part) => {
            const [name, ...values] = part.trim().split(/\s+/);
            return [name, values];
        }),
    );
}

const NONCE = createNonce();

test("nonce her çağrıda farklı ve en az 128 bit", () => {
    const values = new Set(Array.from({ length: 200 }, () => createNonce()));
    assert.equal(values.size, 200);
    for (const value of values) {
        assert.match(value, /^[A-Za-z0-9+/]+={0,2}$/);
        assert.ok(Buffer.from(value, "base64").length >= 16);
    }
});

test("betikler yalnızca nonce ve strict-dynamic ile çalışır", () => {
    const csp = parse(buildCsp({ nonce: NONCE, dev: false, apiOrigin: null }));
    assert.deepEqual(csp["script-src"], ["'self'", `'nonce-${NONCE}'`, "'strict-dynamic'"]);
    assert.ok(!csp["script-src"].includes("'unsafe-inline'"));
    assert.ok(!csp["script-src"].includes("'unsafe-eval'"));
});

test("üretimde eval yok, geliştirmede var", () => {
    assert.ok(!buildCsp({ nonce: NONCE, dev: false }).includes("unsafe-eval"));
    assert.ok(parse(buildCsp({ nonce: NONCE, dev: true }))["script-src"].includes("'unsafe-eval'"));
});

test("çerçeveleme, eklenti, base ve form hedefi kısıtlı", () => {
    const csp = parse(buildCsp({ nonce: NONCE, dev: false }));
    assert.deepEqual(csp["frame-ancestors"], ["'none'"]);
    assert.deepEqual(csp["object-src"], ["'none'"]);
    assert.deepEqual(csp["base-uri"], ["'none'"]);
    assert.deepEqual(csp["form-action"], ["'self'"]);
    assert.deepEqual(csp["default-src"], ["'self'"]);
});

test("aynı kökende API için ek kaynak yazılmaz", () => {
    for (const apiOrigin of [null, undefined, "", "   "]) {
        const csp = parse(buildCsp({ nonce: NONCE, dev: false, apiOrigin }));
        assert.deepEqual(csp["connect-src"], ["'self'"]);
        assert.deepEqual(csp["img-src"], ["'self'", "data:", "blob:"]);
    }
});

test("ayrı API kökeni yalnızca köken olarak eklenir", () => {
    const csp = parse(buildCsp({ nonce: NONCE, dev: true, apiOrigin: "http://localhost:8000/api/v1?x=1" }));
    assert.deepEqual(csp["connect-src"], ["'self'", "http://localhost:8000"]);
    assert.ok(csp["img-src"].includes("http://localhost:8000"));
    assert.ok(!csp["script-src"].includes("http://localhost:8000"));
});

test("köken normalleştirme tehlikeli değerleri reddeder", () => {
    assert.equal(normalizeOrigin("https://api.ornek.com/yol"), "https://api.ornek.com");
    assert.equal(normalizeOrigin("https://kullanici:parola@api.ornek.com"), "https://api.ornek.com");
    assert.equal(normalizeOrigin("javascript:alert(1)"), null);
    assert.equal(normalizeOrigin("data:text/html,x"), null);
    assert.equal(normalizeOrigin("*"), null);
    assert.equal(normalizeOrigin("http://a.com; script-src *"), null);
    assert.equal(normalizeOrigin("ftp://a.com"), null);
});

test("API kökeni üzerinden yeni yönerge enjekte edilemez", () => {
    const policy = buildCsp({ nonce: NONCE, dev: false, apiOrigin: "https://a.com; script-src *" });
    assert.ok(!policy.includes("script-src *"));
    assert.deepEqual(parse(policy)["connect-src"], ["'self'"]);
});

test("biçimi bozuk nonce reddedilir", () => {
    for (const nonce of ["", "kisa", "abc'; script-src *", "a".repeat(20) + " 'unsafe-inline'"]) {
        assert.throws(() => buildCsp({ nonce, dev: false }), /nonce/);
    }
});

test("her yönerge bir kez yazılır", () => {
    const names = buildCsp({ nonce: NONCE, dev: true, apiOrigin: "http://localhost:8000" })
        .split(";")
        .map((part) => part.trim().split(/\s+/)[0]);
    assert.equal(new Set(names).size, names.length);
});
