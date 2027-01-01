// Altın ve döviz miktarları, birim fiyatlar ve web arayüzünden aktarılan metinler.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createTranslator } from "use-intl/core";
import { decimalInput, decimalText, formatPrice, rateGroups, rateSources, SYMBOLS, unitOf } from "../src/utils/assets.ts";
import { formatTime } from "../src/utils/format.ts";

const json = (path) => JSON.parse(readFileSync(new URL(path, import.meta.url), "utf8"));

test("miktar ve birim fiyat web arayüzündeki gibi yazılır", () => {
    assert.deepEqual(["12.5", "1250", "1250000.5", "3.0000", "0.25"].map((q) => decimalText(q, "tr")), ["12,5", "1.250", "1.250.000,5", "3", "0,25"]);
    assert.equal(decimalText("1250.75", "en"), "1,250.75");
    assert.deepEqual(["51.3161", "5123.4567", "0.0338", "1.0000", "0.9999", "2.0050"].map((p) => formatPrice(p, "tr")), ["₺51,32", "₺5.123,46", "₺0,0338", "₺1,00", "₺0,9999", "₺2,01"]);
    assert.deepEqual([unitOf("gold"), unitOf("quarter"), unitOf("usd"), SYMBOLS.length], ["gram", "piece", "currency", 16]);
});

// Sunucudaki DecimalInput ile aynı tablo (tests/Unit/PortfolioLedgerTest.php).
test("yazılan miktar dile göre okunur", () => {
    for (const [text, locale, expected] of [
        ["12,5", "tr", "12.5"], ["12.5", "tr", "12.5"], ["1.234", "tr", "1234"], ["1,234", "tr", "1.234"], ["1,234", "en", "1234"], ["1.234", "en", "1.234"],
        ["1.234,5678", "tr", "1234.5678"], ["1,234.5678", "en", "1234.5678"], ["1.234.567", "tr", "1234567"], ["0,234", "en", "0.234"], ["0.234", "tr", "0.234"],
        ["1 250,75", "tr", "1250.75"], [",5", "tr", "0.5"], ["12", "tr", "12"], ["12,34,5", "tr", "12,34,5"], ["abc", "tr", "abc"], ["", "tr", ""], [",", "tr", ","],
    ]) assert.equal(decimalInput(text, locale), expected, `${locale} "${text}"`);
});

test("fiyat saati: bugünse yalnızca saat", () => {
    const now = new Date(2026, 11, 27, 15, 0);
    assert.equal(formatTime(new Date(2026, 11, 27, 9, 5).toISOString(), "tr", now), "09:05");
    assert.equal(formatTime(new Date(2026, 11, 26, 23, 59).toISOString(), "tr", now), "26 Ara 23:59");
});

test("web'den aktarılan metinlerin yer tutucuları iki dilde de aynıdır ve doldurulur", () => {
    const flat = (o, prefix = "") => Object.entries(o).flatMap(([k, v]) => (typeof v === "object" ? flat(v, `${prefix}${k}.`) : [[prefix + k, v]]));
    // Çoğulun kalıp sayısı dile göre değişir; doldurulacak adlar aynı olmalıdır. Kalıbın kendi metni ("=0 {Today}") ad değildir.
    const names = (text) => [...new Set([...text.matchAll(/(?<!(?:=\d+|other) )\{(\w+)(?:\}|, plural)/g)].map((m) => m[1]))].sort();
    const tr = json("../src/messages/server.tr.json");
    const en = json("../src/messages/server.en.json");
    const english = new Map(flat(en));
    assert.equal(flat(tr).length, english.size);
    for (const [key, text] of flat(tr)) {
        assert.deepEqual(names(text), names(english.get(key) ?? ""), key);
        for (const [locale, messages] of [["tr", tr], ["en", en]]) {
            const translate = createTranslator({ locale, messages, timeZone: "Europe/Istanbul", onError: (e) => assert.fail(`${locale} ${key}: ${e.message}`) });
            for (const count of names(text).includes("count") ? [0, 1, 5] : [1]) {
                const values = Object.fromEntries(names(text).map((n) => [n, n === "count" ? count : "x"]));
                assert.doesNotMatch(translate(key, values), /[{}]|(^|\s):[a-z]/, `${locale} ${key}`);
            }
        }
    }
    const inEnglish = createTranslator({ locale: "en", messages: en, timeZone: "Europe/Istanbul" });
    assert.deepEqual([0, 1, 5].map((count) => inEnglish("scenarios.list.changes", { count })), ["No changes", "1 change", "5 changes"]);
});

test("kurlar bölümlere ayrılır, her kaynağın en son saati yazılır", () => {
    const rate = (symbol, source, quoted_at) => ({ symbol, source, quoted_at });
    const rates = [rate("gold", "truncgil", "2026-12-27T09:00:00+00:00"), rate("usd", "tcmb", "2026-12-26T12:30:00+00:00"), rate("silver", "truncgil", "2026-12-27T12:01:00+03:00")];
    assert.deepEqual(rateGroups(rates).map((g) => [g.group, g.items.map((r) => r.symbol)]), [["metals", ["gold", "silver"]], ["currencies", ["usd"]]]);
    assert.deepEqual(rateGroups([rates[1]]).map((g) => g.group), ["currencies"]);
    assert.deepEqual(rateSources(rates), [{ source: "truncgil", at: "2026-12-27T12:01:00+03:00" }, { source: "tcmb", at: "2026-12-26T12:30:00+00:00" }]);
});

test("yıl özeti, güvenlik ve borsa kavramları iki dilde de eksiksizdir", () => {
    const text = (locale) => createTranslator({ locale, messages: json(`../src/messages/server.${locale}.json`), timeZone: "Europe/Istanbul" });
    assert.equal(text("tr")("year.title", { year: 2026 }), "2026 özeti");
    assert.equal(text("en")("settings.reminder.days", { count: 1 }), "1 day before");
    assert.equal(text("en")("settings.reminder.days", { count: 3 }), "3 days before");
    const [tr, en] = ["tr", "en"].map((locale) => text(locale).raw("stocks.terms.items"));
    assert.equal(tr.length, en.length);
    for (const item of [...tr, ...en]) assert.ok(item.name && item.text && item.example);
});
