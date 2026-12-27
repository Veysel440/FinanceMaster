import { test } from "node:test";
import assert from "node:assert/strict";
import { dayToDate, formatDate, formatMoney, formatMonth, isoDate } from "../src/utils/format.ts";

test("tutar web arayüzüyle (Intl) aynı yazılır", () => {
    for (const [locale, tag] of [["tr", "tr-TR"], ["en", "en-US"]]) {
        for (const currency of ["TRY", "USD", "EUR"]) {
            const intl = new Intl.NumberFormat(tag, { style: "currency", currency });
            for (const amount of ["0.00", "0.05", "7.50", "999.99", "1000.00", "12345.67", "1234567.89", "999999999.99"]) {
                assert.equal(formatMoney(amount, currency, locale), intl.format(Number(amount)), `${locale} ${currency} ${amount}`);
            }
        }
    }
});

test("işaret yazılmaz, büyük tutar kuruşunu yitirmez, gizliyken rakam sızmaz", () => {
    assert.equal(formatMoney("-1250.50", "TRY", "tr"), "₺1.250,50");
    assert.equal(formatMoney("9999999999999.99", "TRY", "tr"), "₺9.999.999.999.999,99");
    assert.equal(formatMoney("1250.50", "TRY", "tr", true), "₺•••");
    assert.equal(formatMoney("5.00", "GBP", "tr"), "GBP\u00a05,00");
});

test("gün saat dilimiyle kaymaz", () => {
    assert.equal(isoDate(dayToDate("2026-12-03")), "2026-12-03");
    assert.equal(isoDate(dayToDate("2026-12-31T00:00:00.000000Z")), "2026-12-31");
    assert.equal(formatDate("2026-12-03", "tr"), "3 Ara 2026");
    assert.equal(formatMonth("2026-12-31", "en"), "December 2026");
});
