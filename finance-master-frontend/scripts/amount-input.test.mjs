// Tutar girişi: "1.234,56" gibi Türkçe yazım API'ye "1234.56" olarak gider.
import { test } from "node:test";
import assert from "node:assert/strict";
import { normalizeAmountInput } from "../src/utils/amountInput.ts";

test("Türkçe yazım: nokta binlik, virgül ondalık", () => {
    assert.equal(normalizeAmountInput("1.234,56"), "1234.56");
    assert.equal(normalizeAmountInput("12.345.678,9"), "12345678.9");
    assert.equal(normalizeAmountInput("45,90"), "45.90");
    assert.equal(normalizeAmountInput(" 1 234,56 "), "1234.56");
    assert.equal(normalizeAmountInput("1 234,56"), "1234.56");
});

test("yalnızca nokta: üç basamaklı gruplar binlik, aksi ondalık", () => {
    assert.equal(normalizeAmountInput("1.234"), "1234");
    assert.equal(normalizeAmountInput("1.234.567"), "1234567");
    assert.equal(normalizeAmountInput("12.5"), "12.5");
    assert.equal(normalizeAmountInput("12.50"), "12.50");
    assert.equal(normalizeAmountInput("1234"), "1234");
    assert.equal(normalizeAmountInput("-1.000"), "-1000");
});

test("anlamsız yazım düzeltilmeye çalışılmaz, sunucu reddeder", () => {
    assert.equal(normalizeAmountInput("1,234,56"), "1,234,56");
    assert.equal(normalizeAmountInput("abc"), "abc");
    assert.equal(normalizeAmountInput(""), "");
});
