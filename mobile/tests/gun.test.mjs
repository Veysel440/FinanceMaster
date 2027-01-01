// Gün takibi: sıra yazımı ve dönemin yazılabileceği hesaplar.
import { test } from "node:test";
import assert from "node:assert/strict";
import { accountCurrency, parseTurns } from "../src/utils/circle.ts";

test("sıralar web formundaki gibi okunur", () => {
    for (const [text, expected] of [["", []], ["  ", []], ["4", [4]], ["4, 9", [4, 9]], [" 4,9 ", [4, 9]], ["4,4", [4]], ["4 9", null], ["4,", null], ["dört", null], ["4.9", null], ["123", null]]) assert.deepEqual(parseTurns(text), expected, `"${text}"`);
});

test("altın verilirken TL hesabı, alınırken yalnızca portföy; para gününde kendi birimi", () => {
    assert.deepEqual([["TRY", false], ["USD", true], [null, false], [null, true]].map(([currency, mine]) => accountCurrency({ currency }, mine)), ["TRY", "USD", "TRY", null]);
});
