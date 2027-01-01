import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { CALCULATORS, percentOf, splitDays } from "../src/utils/stocks.ts";

test("yüzde iki dilde de işaretiyle yazılır", () => {
    assert.equal(percentOf("-60.0", "tr"), "−%60,0");
    assert.equal(percentOf("-60.0", "en"), "−60.0%");
    assert.equal(percentOf("26.3", "tr", true), "+%26,3");
    assert.equal(percentOf("0.0", "tr", true), "%0,0");
    assert.equal(percentOf("26.3", "en"), "26.3%");
});

test("bugünkü borsa günü yaklaşandır, geçenler yeniden eskiye sıralanır", () => {
    const days = ["2027-01-01", "2027-01-05", "2027-01-10", "2027-02-01"].map((on_date) => ({ on_date }));
    const { next, past } = splitDays(days, "2027-01-10");
    assert.deepEqual(next.map((d) => d.on_date), ["2027-01-10", "2027-02-01"]);
    assert.deepEqual(past.map((d) => d.on_date), ["2027-01-05", "2027-01-01"]);
});

test("hesaplayıcı alanları sunucudakiyle aynıdır ve hepsinin metni vardır", () => {
    const php = readFileSync(new URL("../../app/Http/Requests/Stock/StockMathRequest.php", import.meta.url), "utf8");
    const names = Object.fromEntries([...php.matchAll(/const (LEVERAGE|RISK|RATIOS|SPLIT) = '([^']+)'/g)].map((m) => [m[1], m[2]]));
    const server = Object.fromEntries([...php.matchAll(/self::(\w+) => \[('.*)\],\n/g)].map(([, kind, body]) => [names[kind], Object.fromEntries([...body.matchAll(/'(\w+)' => \['(\w+)', (true|false)\]/g)].map((m) => [m[1], [m[2], m[3] === "true"]]))]));
    assert.deepEqual(CALCULATORS, server);
    for (const locale of ["tr", "en"]) {
        const { calc } = JSON.parse(readFileSync(new URL(`../src/messages/server.${locale}.json`, import.meta.url), "utf8")).stocks;
        for (const [kind, fields] of Object.entries(CALCULATORS)) {
            assert.ok(calc[kind].title && calc[kind].text && calc[kind].limits, kind);
            for (const field of Object.keys(fields)) assert.ok(calc.fields[field], field);
        }
    }
});
