// Tutar girişi: "1.234,56" ve "1,234.56" API'ye "1234.56" olarak gider.
import { test } from "node:test";
import assert from "node:assert/strict";
import { AMOUNT_PATTERN, normalizeAmountInput } from "../src/utils/amountInput.ts";

test("Türkçe yazım: nokta binlik, virgül ondalık", () => {
    assert.equal(normalizeAmountInput("1.234,56"), "1234.56");
    assert.equal(normalizeAmountInput("12.345.678,9"), "12345678.9");
    assert.equal(normalizeAmountInput("45,90"), "45.90");
    assert.equal(normalizeAmountInput(" 1 234,56 "), "1234.56");
    assert.equal(normalizeAmountInput("1 234,56"), "1234.56");
});

test("İngilizce yazım: virgül binlik, nokta ondalık", () => {
    assert.equal(normalizeAmountInput("4,250.00"), "4250.00");
    assert.equal(normalizeAmountInput("1,234,567.8"), "1234567.8");
    assert.equal(normalizeAmountInput("-1,234.56"), "-1234.56");
    assert.equal(normalizeAmountInput("1,234,567"), "1234567");
});

test("tek virgül ondalık kalır: '1,234' 1234 sayılmaz, sunucu üç ondalığı reddeder", () => {
    assert.equal(normalizeAmountInput("1,234"), "1.234");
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
    for (const text of ["1.23,45", "12,34.56", "1234,567.89", "1.234,567.89", "1,234.567,89", "1.234.56,7"]) {
        assert.equal(normalizeAmountInput(text), text);
    }
    assert.equal(normalizeAmountInput("abc"), "abc");
    assert.equal(normalizeAmountInput(""), "");
});

test("alan kalıbı açık yazımları alır, iki anlamlı ve bozuk olanları almaz", () => {
    // Tarayıcı kalıbı böyle, "v" bayrağıyla derler.
    const field = new RegExp(`^(?:${AMOUNT_PATTERN})$`, "v");
    for (const text of ["1250", "45,90", "12.5", "4,250.00", "4.250,00", "1,234,567", "1.234.567"]) {
        assert.ok(field.test(text), text);
        assert.match(normalizeAmountInput(text), /^\d+(\.\d{1,2})?$/, text);
    }
    for (const text of ["1.234", "1,234", "1.23,45", "1,234.567", "1234,567.89", "-5", ""]) assert.ok(!field.test(text), text);
});
