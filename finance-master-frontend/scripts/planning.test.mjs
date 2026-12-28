// Takvim, taksit ve otomatik birikim yardımcıları: Next.js ve mobil uygulama birlikte kullanır.
import { test } from "node:test";
import assert from "node:assert/strict";
import { autosavePayload } from "../src/utils/autosave.ts";
import { byDate, monthGrid, monthTotals, shiftMonth } from "../src/utils/calendar.ts";
import { splitInstallments } from "../src/utils/installments.ts";

test("ay kaydırma yıl sınırını geçer", () => {
    assert.equal(shiftMonth("2026-12", 1), "2027-01");
    assert.equal(shiftMonth("2026-01", -11), "2025-02");
});

test("ay pazartesiyle başlar, her hafta yedi hücredir", () => {
    const weeks = monthGrid("2026-02"); // 1 Şubat 2026 pazar
    assert.deepEqual(weeks[0], [null, null, null, null, null, null, "2026-02-01"]);
    assert.ok(weeks.every((w) => w.length === 7));
    assert.equal(weeks.flat().filter(Boolean).length, 28);
    assert.equal(monthGrid("2028-02").flat().filter(Boolean).at(-1), "2028-02-29");
});

test("takvim toplamı: başka birim, geçmiş plan, kart ödemesi ve beklenen alacak katılmaz", () => {
    const event = (kind, amount, rest = {}) => ({ kind, amount, type: "expense", currency: "TRY", date: "2026-12-28", title: "", ref_id: 1, ...rest });
    const data = {
        days: [
            { date: "2026-12-01", currency: "TRY", income: "0.10", expense: "0.20" },
            { date: "2026-12-02", currency: "TRY", income: "0.20", expense: "-0.05" },
            { date: "2026-12-02", currency: "USD", income: "99.00", expense: "99.00" },
        ],
        events: [
            event("recurring", "10.00"),
            event("installment", "5.55"),
            event("recurring", "7.00", { date: "2026-12-26" }),
            event("card_due", "100.00"),
            event("receivable", "50.00", { type: "income" }),
            event("recurring", "20.00", { type: "income" }),
            event("loan", "1.00", { currency: "EUR" }),
        ],
    };
    assert.deepEqual(monthTotals(data, "TRY", "2026-12-27"), { income: 30, expense: 15, plannedIncome: 2000, plannedExpense: 1555 });
    assert.equal(byDate(data).days.get("2026-12-02").length, 2);
    assert.equal(byDate(data).events.get("2026-12-28").length, 6);
});

test("taksitler toplamı tutar, artan kuruş ilk taksittedir", () => {
    assert.deepEqual(splitInstallments(10000, 3), { first: 3334, rest: 3333 });
    assert.deepEqual(splitInstallments(12000, 6), { first: 2000, rest: 2000 });
});

test("birikim planı yalnızca kendi türünün alanını, para taşımayı ise her zaman açıkça gönderir", () => {
    const plan = { mode: "percent", amount: "5.00", percent: "10", day: 3, moves_money: false, from_account_id: null, to_account_id: null };
    const sent = autosavePayload(plan, true);
    assert.equal("amount" in sent, false);
    assert.deepEqual([sent.percent, sent.moves_money, sent.paused], ["10", false, true]);
});
