// Ekran dosyaları yönlendiricinin kendisidir: oturum koruması klasörle sağlanır.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";

const app = new URL("../src/app/", import.meta.url);
const read = (path) => readFileSync(new URL(path, app), "utf8");

test("oturumsuz açılan ekranlar giriş, kayıt ve şifre istemedir", () => {
    const guests = ["giris", "sifremi-unuttum", "uye-ol"];
    assert.deepEqual(readdirSync(app).sort(), ["(uygulama)", "_layout.tsx", ...guests.map((name) => `${name}.tsx`)]);
    const [, signedOut] = read("_layout.tsx").split("guard={user === null}");
    assert.deepEqual([...signedOut.matchAll(/<Stack\.Screen name="([^"]+)"/g)].map((m) => m[1]).sort(), guests);
    assert.match(read("_layout.tsx"), /guard=\{user !== null\}>\s*<Stack\.Screen name="\(uygulama\)" \/>/);
});

test("yönlendirilen her adresin dosyası var", () => {
    const files = readdirSync(app, { recursive: true }).map((f) => f.replaceAll("\\", "/")).filter((f) => f.endsWith(".tsx"));
    const targets = files.flatMap((f) => [...read(f).matchAll(/(?:href: |pathname: |router\.\w+\()"\/([a-z-]+)"/g)].map((m) => m[1]));
    assert.ok(targets.length > 15);
    for (const name of new Set(targets)) assert.ok(["", "(uygulama)/", "(uygulama)/(defter)/"].some((folder) => existsSync(new URL(`${folder}${name}.tsx`, app))), name);
});

test("form olarak açılan her adın dosyası var", () => {
    const forms = read("(uygulama)/_layout.tsx").match(/FORMS = \[([^\]]+)\]/)[1].match(/[a-z-]+/g);
    for (const name of forms) assert.match(read(`(uygulama)/${name}.tsx`), /FormScreen/, name);
});

test("kaydırılan sayfa durum çubuğunun altında başlar", () => {
    // Boşluk içeriğe verilirse sayfa kayınca yazılar saatin altına girer.
    const src = new URL("../src/", import.meta.url);
    const files = readdirSync(src, { recursive: true }).filter((f) => f.endsWith(".tsx")).map((f) => readFileSync(new URL(f.replaceAll("\\", "/"), src), "utf8"));
    const contents = files.flatMap((code) => code.match(/contentContainerStyle=\{\{.*\}\}/g) ?? []);
    assert.ok(contents.length >= 5);
    for (const style of contents) assert.doesNotMatch(style, /insets\.top/);
});
