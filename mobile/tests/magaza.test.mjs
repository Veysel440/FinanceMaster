// Mağaza metinleri: sınırı aşan metni mağaza reddeder ya da keser. Sınırların kaynağı: docs/magazaya-cikis.md.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";

const texts = Object.fromEntries(
    [...readFileSync(new URL("../../docs/magaza-metinleri.md", import.meta.url), "utf8").matchAll(/^```text (\S+)\r?\n([\s\S]*?)\r?\n```$/gm)].map(([, name, text]) => [name, text.replaceAll("\r\n", "\n")]),
);
const characters = (text) => text.length;
const bytes = (text) => Buffer.byteLength(text);
const LIMITS = { ad: [30, characters], altbaslik: [30, characters], kisa: [80, characters], aciklama: [4000, characters], anahtar: [100, bytes], tanitim: [170, characters], surum: [500, characters], inceleme: [4000, bytes] };

test("mağaza metinleri iki dilde de vardır ve sınırı aşmaz", () => {
    for (const [field, [limit, size]] of Object.entries(LIMITS)) {
        for (const locale of field === "inceleme" ? ["en"] : ["tr", "en"]) {
            const text = texts[`${field}-${locale}`];
            assert.ok(text?.trim(), `${field}-${locale} yok`);
            assert.ok(size(text) <= limit, `${field}-${locale}: ${size(text)} > ${limit}`);
        }
    }
});

test("depodaki inceleme notunda gerçek hesap ya da adres yoktur", () => {
    for (const label of ["Email", "Password"]) assert.match(texts["inceleme-en"], new RegExp(`^${label}: <[^>]+>$`, "m"));
    assert.match(texts["inceleme-en"], /https:\/\/<server>\//);
});

test("ekran görüntüsü turunun dokunduğu adlar uygulamadakilerle aynıdır", () => {
    const flow = readFileSync(new URL("../cihaz/ekranlar.yaml", import.meta.url), "utf8");
    const KEYS = { OZET: "common.nav.overviewShort", ISLEMLER: "common.nav.transactions", MENU: "common.nav.menu", BUTCELER: "common.nav.budgets", HEDEFLER: "common.nav.goals", TAKVIM: "common.nav.calendar", KARTLAR: "common.nav.cards", NET_VARLIK: "networth.title", RAPORLAR: "common.nav.reports", KURLAR: "rates.title", YIL: "yearReview", PLAN: "plan.title", FON: "fund.title", SAGLIK: "health.title", ICGORULER: "insights.title", KATEGORILER: "categories.header.title", ABONELIKLER: "subscriptions.title", MUTABAKAT: "reconcile.open", YUKLENIYOR: "common.state.loading", GERI: "mobile.nav.back", HESAPLAR: "mobile.tabs.accounts", HESAP_AC: "accounts.accountForm.createTitle", HESAP_ADI: "accounts.accountForm.name", HESABI_KAYDET: "accounts.accountForm.create", TRANSFER: "accounts.transferForm.title", NEREDEN: "accounts.transferForm.from", NEREYE: "accounts.transferForm.to", TUTAR: "accounts.transferForm.amount", TRANSFERI_SIL: "accounts.transfers.deleteItem", SIL: "accounts.transfers.delete" };
    const json = (path) => JSON.parse(readFileSync(new URL(path, import.meta.url), "utf8"));
    const messages = (locale) => ({ ...json(`../src/messages/server.${locale}.json`), mobile: json(`../src/messages/${locale}.json`), ...Object.fromEntries(["common", "auth", "accounts"].map((name) => [name, json(`../../finance-master-frontend/src/messages/${locale}/${name}.json`)])) });
    const label = (locale, key) => key.split(".").reduce((group, part) => group[part], messages(locale));
    for (const locale of ["tr", "en"]) {
        const lines = flow.split("\n").filter((l) => l.includes(`DIL: ${locale},`)).join();
        for (const [name, key] of Object.entries(KEYS)) assert.ok(lines.includes(` ${name}: "${label(locale, key)}"`), `${locale} ${name}`);
        // Gönder düğmesi formun başlığıyla aynı adı taşır; hesap.yaml ikisine tek adla dokunur.
        assert.equal(label(locale, "accounts.transferForm.submit"), label(locale, KEYS.TRANSFER));
    }
    for (const [locale, key] of [["en", "auth.fields.email"], ["en", "auth.fields.password"], ["tr", "common.nav.settings"], ["en", "mobile.tabs.more"], ["en", "common.language.en"], ["en", "mobile.nav.back"], ["tr", "mobile.nav.back"]]) {
        assert.ok(flow.includes(`: "${label(locale, key)}"`), `${locale} ${key}`);
    }
});

test("Play görselleri istenen boyuttadır", () => {
    // PNG başlığı: genişlik, yükseklik, renk türü (2: saydamlıksız, 6: saydamlık kanallı).
    const header = (name) => {
        const png = readFileSync(new URL(`../magaza/${name}.png`, import.meta.url));
        return [png.readUInt32BE(16), png.readUInt32BE(20), png[25]];
    };
    assert.deepEqual(header("play-one-cikan"), [1024, 500, 2]);
    assert.deepEqual(header("play-simge-512"), [512, 512, 6]);
});
