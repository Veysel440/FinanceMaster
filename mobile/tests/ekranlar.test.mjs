// Ekran dosyaları yönlendiricinin kendisidir: oturum koruması klasörle sağlanır.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";

const app = new URL("../src/app/", import.meta.url);
const read = (path) => readFileSync(new URL(path, app), "utf8");

test("oturumsuz açılan tek ekran giriştir", () => {
    assert.deepEqual(readdirSync(app).sort(), ["(uygulama)", "_layout.tsx", "giris.tsx"]);
    assert.match(read("_layout.tsx"), /guard=\{user !== null\}>\s*<Stack\.Screen name="\(uygulama\)" \/>/);
});

test("yönlendirilen her adresin dosyası var", () => {
    const files = readdirSync(app, { recursive: true }).map((f) => f.replaceAll("\\", "/")).filter((f) => f.endsWith(".tsx"));
    const targets = files.flatMap((f) => [...read(f).matchAll(/(?:href: |pathname: |router\.\w+\()"\/([a-z-]+)"/g)].map((m) => m[1]));
    assert.ok(targets.length > 15);
    for (const name of new Set(targets)) assert.ok(existsSync(new URL(`(uygulama)/${name}.tsx`, app)) || existsSync(new URL(`(uygulama)/(defter)/${name}.tsx`, app)), name);
});

test("form olarak açılan her adın dosyası var", () => {
    const forms = read("(uygulama)/_layout.tsx").match(/FORMS = \[([^\]]+)\]/)[1].match(/[a-z-]+/g);
    for (const name of forms) assert.match(read(`(uygulama)/${name}.tsx`), /FormScreen/, name);
});
