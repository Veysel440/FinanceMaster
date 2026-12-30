// Next.js istemcisiyle ortak parçalar: renkler, dil dosyaları; telefon motorunda eksik olabilecek Intl.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createTranslator } from "use-intl/core";
import { COLORS } from "../src/theme/colors.ts";
import { byDay, dayNet } from "../src/utils/ledger.ts";

const read = (path) => readFileSync(new URL(path, import.meta.url), "utf8");
const json = (path) => JSON.parse(read(path));
const keys = (o, prefix = "") => Object.entries(o).flatMap(([k, v]) => (typeof v === "object" ? keys(v, `${prefix}${k}.`) : [prefix + k]));

test("renkler web arayüzüyle aynı", () => {
    const css = read("../../finance-master-frontend/src/styles/globals.css");
    for (const [theme, selector] of [["light", ":root {"], ["dark", ".dark {"]]) {
        const block = css.split(`\n${selector}`)[1].split("}")[0];
        const web = Object.fromEntries([...block.matchAll(/--([a-z0-9-]+): (#[0-9a-f]{6});/g)].map(([, name, value]) => [name, value]));
        for (const [name, value] of Object.entries(COLORS[theme])) {
            const cssName = name.replace(/([A-Z])/g, "-$1").replace(/([a-z])(\d)/g, "$1-$2").toLowerCase();
            assert.equal(value, web[cssName], `${theme} ${cssName}`);
        }
    }
});

test("telefona özel metinler iki dilde de aynı anahtarlara sahip", () => {
    assert.deepEqual(keys(json("../src/messages/en.json")), keys(json("../src/messages/tr.json")));
});

test("motorda çoğul desteği olmasa da çoğul metinler yazılır", async () => {
    delete Intl.PluralRules;
    delete Intl.Locale;
    delete Intl.getCanonicalLocales;
    await import("../src/i18n/polyfills.ts");
    const text = (locale, total) =>
        createTranslator({ locale, messages: json(`../../finance-master-frontend/src/messages/${locale}/transactions.json`), timeZone: "Europe/Istanbul" })("export.scope", { total });
    assert.match(text("en", 1), /\b1 \w+[^s] /);
    assert.match(text("en", 5), /\b5 \w+s\b/);
    assert.match(text("tr", 5), /5 işlem/);
});

test("defter günlere bölünür, sayfalar arasında yinelenen kayıt bir kez görünür", () => {
    const entry = (id, date) => ({ id, date });
    assert.deepEqual(
        byDay([entry(3, "2026-12-26"), entry(2, "2026-12-26T00:00:00Z"), entry(2, "2026-12-26"), entry(1, "2026-12-25")]).map((s) => [s.day, s.data.map((e) => e.id)]),
        [["2026-12-26", [3, 2]], ["2026-12-25", [1]]],
    );
});

test("günün neti para birimlerini toplamaz, ters kayıt geri ekler", () => {
    const row = (type, amount, currency = "TRY") => ({ type, amount, currency });
    assert.deepEqual(dayNet([row("expense", "100.10"), row("income", "0.20"), row("expense", "-40.00"), row("expense", "5.00", "USD")]), [["TRY", -5990], ["USD", -500]]);
});
