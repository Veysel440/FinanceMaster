import { test } from "node:test";
import assert from "node:assert/strict";
import { addDays, amountText, dayToDate, formatDate, formatMoney, formatMonth, formatWhole, isoDate, percentText, shareText, weekdayNames } from "../src/utils/format.ts";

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
    assert.equal(formatMonth("2026-12", "tr"), "Aralık 2026");
    assert.equal(addDays("2026-12-31", 1), "2027-01-01");
    assert.equal(addDays("2026-03-01", -1), "2026-02-28");
    assert.deepEqual([weekdayNames("tr")[0], weekdayNames("en")[6]], ["Pzt", "Sun"]);
});

test("form alanı ve eksen metni", () => {
    assert.equal(amountText("1250.50", "tr"), "1250,50");
    assert.equal(amountText(null, "tr"), "");
    assert.equal(formatWhole(-500000, "TRY", "tr"), "−₺5.000");
    assert.equal(formatWhole(123456700, "USD", "en"), "$1,234,567");
});

test("yüzdeler: gereksiz sıfır yazılmaz, küçük pay bir ondalıkla yazılır", () => {
    assert.deepEqual(["10.00", "12.50", "0.25", "100"].map((p) => percentText(p, "tr")), ["10", "12,5", "0,25", "100"]);
    assert.equal(shareText(425, 10000, "tr"), "4,3");
    assert.equal(shareText(500, 10000, "en"), "5");
    assert.equal(shareText(3333, 10000, "en"), "33");
    assert.equal(shareText(0, 0, "tr"), "0");
});
