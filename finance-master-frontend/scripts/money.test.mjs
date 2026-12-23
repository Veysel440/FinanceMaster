// Kuruşla toplama, bütçe durumu ve içe aktarma seçimi.
import { test } from "node:test";
import assert from "node:assert/strict";
import { minorOf, parseMinor, sumMinor } from "../src/utils/money.ts";
import { budgetPeriod, budgetTotals, budgetUsage, periodProgress } from "../src/utils/budget.ts";
import { initialPicks, keepPicks } from "../src/utils/importPicks.ts";

test("ondalık metin kuruşa kayıpsız çevrilir", () => {
    assert.equal(parseMinor("1250.50"), 125050);
    assert.equal(parseMinor("-0.05"), -5);
    assert.ok(Object.is(parseMinor("-0.00"), 0));
    assert.equal(parseMinor("7.5"), 750);
    assert.equal(parseMinor("999999999.99"), 99999999999);
    assert.equal(parseMinor("1,5"), null);
    assert.equal(parseMinor(""), null);
    assert.equal(sumMinor(["0.10", "0.20", null, undefined]), 30);
    assert.equal(minorOf(1.15), 115);
});

const budget = (amount, spent, extra = {}) => ({ amount, currency: "TRY", rollover: null, status: { spent }, ...extra });
const available = (value) => ({ rollover: { mode: "both", carried: "0.00", available: value, provisional: false } });

test("bütçe durumu devir dahil sınıra göre", () => {
    assert.deepEqual(budgetUsage(budget("1000.00", "900.00", available("1500.00"))), {
        limit: 150000, spent: 90000, remaining: 60000, percent: 60, exceeded: false, near: false,
    });
    assert.equal(budgetUsage(budget("1000.00", "900.00", available("950.00"))).near, true);
    assert.equal(budgetUsage(budget("1000.00", "900.00", available("850.00"))).exceeded, true);
    assert.equal(budgetUsage(budget("100.00", "100.00")).exceeded, false);
});

test("sıfır ya da eksi sınır sıfıra bölmez", () => {
    assert.equal(budgetUsage(budget("100.00", "0.00", available("0.00"))).percent, 0);
    assert.equal(budgetUsage(budget("100.00", "5.00", available("0.00"))).percent, 100);
    const minus = budgetUsage(budget("100.00", "0.00", available("-50.00")));
    assert.deepEqual([minus.percent, minus.exceeded, minus.remaining], [100, true, -5000]);
});

test("bütçe toplamı para birimi başına", () => {
    assert.deepEqual(budgetTotals([budget("0.10", "0.10"), budget("20.00", "5.00", { currency: "USD" }), budget("0.20", "0.20")]), [
        { currency: "TRY", spent: 30, limit: 30 },
        { currency: "USD", spent: 500, limit: 2000 },
    ]);
});

test("dönemin geçen kısmı maaş gününden sayılır", () => {
    const salary = { start: "2026-12-15", end: "2027-01-14" };
    assert.equal(periodProgress(salary, "2026-12-15"), 1 / 31);
    assert.equal(periodProgress(salary, "2027-01-14"), 1);
    assert.equal(periodProgress(salary, "2026-12-14"), undefined);
    assert.equal(periodProgress(salary, "2027-01-15"), undefined);
    assert.deepEqual(budgetPeriod({ month: "2028-02", period: null }), { start: "2028-02-01", end: "2028-02-29" });
    assert.equal(budgetPeriod({ month: "2026-12", period: salary }), salary);
});

const row = (line, extra = {}) => ({ line, date: "2026-12-01", type: "expense", amount: "10.00", error: null, duplicate: false, uncertain: false, category_id: null, ...extra });

test("belirsiz, tekrar ve hatalı satır kendiliğinden seçilmez", () => {
    const picks = initialPicks([row(1, { category_id: 4 }), row(2, { uncertain: true }), row(3, { duplicate: true }), row(4, { error: "date_invalid" })]);
    assert.deepEqual(Object.values(picks).map((p) => p.include), [true, false, false, false]);
    assert.equal(picks[1].category, "4");
});

test("yeniden önizlemede seçim korunur, durumu değişen satır varsayılana döner", () => {
    const before = [row(1), row(2), row(3), row(4)];
    const picks = { 1: { include: false, category: "7" }, 2: { include: true, category: "8" }, 3: { include: true, category: "" }, 4: { include: false, category: "9" } };
    const after = [row(1), row(2, { duplicate: true }), row(3, { category_id: 5 }), row(4, { amount: "11.00" })];
    assert.deepEqual(keepPicks(before, picks, after), {
        1: { include: false, category: "7" },
        2: { include: false, category: "8" },
        3: { include: true, category: "5" },
        4: { include: true, category: "" },
    });
});
