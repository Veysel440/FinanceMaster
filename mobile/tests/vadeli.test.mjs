// Vadeli hesap: toplamlar, yenileme günü ve paranın geçebileceği hesaplar.
import { test } from "node:test";
import assert from "node:assert/strict";
import { depositAccounts, depositTotals, renewedUntil } from "../src/utils/deposit.ts";

test("toplamlar para birimi başınadır ve kuruşu kaybetmez", () => {
    const item = (currency, principal, net) => ({ currency, principal, net });
    assert.deepEqual(depositTotals([item("USD", "1000.00", "3.05"), item("TRY", "0.10", "0.10"), item("TRY", "0.20", "0.20")]), [{ currency: "TRY", principal: 0.3, net: 0.3 }, { currency: "USD", principal: 1000, net: 3.05 }]);
    assert.deepEqual(depositTotals([]), []);
});

test("yenilenen hesap aynı süre kalır", () => {
    assert.equal(renewedUntil({ matures_on: "2027-01-20", days: 32 }), "2027-02-21");
});

test("aynı birimdeki açık hesaplar; düzeltirken bağlı hesap arşivde de kalır", () => {
    const account = (id, currency, type = "bank", archived = false) => ({ id, currency, type, archived });
    const accounts = [account(1, "TRY"), account(2, "USD"), account(3, "TRY", "credit_card"), account(4, "TRY", "bank", true)];
    assert.deepEqual(depositAccounts(accounts, "TRY").map((a) => a.id), [1]);
    assert.deepEqual(depositAccounts(accounts, "TRY", 4).map((a) => a.id), [1, 4]);
});
