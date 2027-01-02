// Süzgeç, bölme, iade, mutabakat ve taksit denemesi: sunucudaki kurallarla aynı kalmalı.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { fuelBody, lockOf, MAX_SPLITS, refundable, shareBody, shareLeft } from "../src/utils/entry.ts";
import { payoffCards, ratesBody } from "../src/utils/cardPayoff.ts";
import { activeFilters, EXPORT_FORMATS, FILTER_KEYS, withFilter } from "../src/utils/entryFilters.ts";
import { markedMinor, signedBalance } from "../src/utils/reconcile.ts";
import { lastTrialDay } from "../src/utils/trial.ts";
import * as rentTax from "../src/utils/rentTax.ts";
import * as vehicle from "../src/utils/vehicle.ts";
import { LEGAL_MONTHS, MAX_NAME } from "../src/utils/warranty.ts";

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");

test("süzgeç: sunucunun kabul ettiği adlar, ters tarih aralığı gönderilmez", () => {
    const query = JSON.parse(read("docs/openapi.json")).paths;
    const names = (path) => query[path].get.parameters.filter((p) => p.in === "query").map((p) => p.name);
    for (const path of ["/transactions", "/transactions/export"]) for (const key of FILTER_KEYS) assert.ok(names(path).includes(key), `${path} ${key}`);
    assert.deepEqual(EXPORT_FORMATS, ["xlsx", "csv"]);
    assert.equal(activeFilters({ q: "çay", type: "income", account_id: 3, from: "2026-12-01", to: undefined }), 2);
    assert.deepEqual(withFilter({ to: "2026-12-10" }, { from: "2026-12-11" }), { from: "2026-12-11", to: undefined });
    assert.deepEqual(withFilter({ to: "2026-12-10" }, { from: "2026-12-10" }), { from: "2026-12-10", to: "2026-12-10" });
});

test("bölme: kalan kuruşu kuruşuna, boş satır gönderilmez", () => {
    assert.equal(MAX_SPLITS, Number(read("app/Actions/Transactions/SyncTransactionSplits.php").match(/const MAX = (\d+);/)[1]));
    const shares = [{ category_id: 2, amount: "0,10" }, { category_id: 3, amount: "0,20" }, { category_id: null, amount: " " }];
    assert.equal(shareLeft("0,30", shares), 0);
    assert.equal(shareLeft("1.250,00", shares), 124970);
    assert.equal(shareLeft("", shares), null);
    assert.deepEqual(shareBody(shares), [{ category_id: 2, amount: "0.10" }, { category_id: 3, amount: "0.20" }]);
    // Yarım satır atılmaz: eksiğini sunucu söyler.
    assert.deepEqual(shareBody([{ category_id: null, amount: "5" }]), [{ category_id: null, amount: "5" }]);
});

test("iade: kalan tutar, iade edilemeyen kayıtlar ve kilitler", () => {
    const entry = { type: "expense", amount: "500.00", refunded_amount: "0.00", is_reversal: false, installment_plan_id: null, loan_id: null, term_deposit_id: null, zakat_payment_id: null };
    assert.deepEqual([refundable(entry), lockOf(entry)], [50000, null]);
    const partly = { ...entry, refunded_amount: "100.50" };
    assert.deepEqual([refundable(partly), lockOf(partly)], [39950, "reversedLocked"]);
    assert.equal(refundable({ ...entry, refunded_amount: "500.00" }), 0);
    for (const change of [{ type: "income" }, { is_reversal: true }, { loan_id: 1 }, { installment_plan_id: 1 }, { zakat_payment_id: 1 }]) assert.equal(refundable({ ...entry, ...change }), 0);
    assert.equal(lockOf({ ...entry, type: "income", term_deposit_id: 1 }), "depositLocked");
    assert.equal(lockOf({ ...entry, zakat_payment_id: 1 }), "zakatLocked");
    assert.deepEqual([lockOf({ ...entry, loan_id: 1 }), lockOf({ ...entry, installment_plan_id: 1 })], ["loanLocked", "installmentLocked"]);
});

test("mutabakat: işaretli hareketler farktan düşer, borç eksi gider", () => {
    const movements = [{ key: "t1", amount: "-120.10" }, { key: "t2", amount: "0.20" }, { key: "r1", amount: "50.00" }];
    assert.equal(markedMinor(movements, new Set()), 0);
    assert.equal(markedMinor(movements, new Set(["t1", "t2", "t9"])), -11990);
    assert.deepEqual([signedBalance("1.250,50", false, false), signedBalance("1.250,50", false, true), signedBalance("1.250,50", true, false), signedBalance("1.250,50", true, true)], ["1250.50", "-1250.50", "-1250.50", "1250.50"]);
    const php = read("app/Services/Reconciliation/Reconciliations.php");
    assert.equal(read("mobile/src/app/(uygulama)/mutabakat.tsx").match(/MAX_MOVEMENTS = (\d+)/)[1], php.match(/MAX_MOVEMENTS = (\d+)/)[1]);
});

test("taksit denemesi en çok altı ay sonrası içindir", () => {
    assert.match(read("app/Services/Cards/InstallmentTrial.php"), /MAX_MONTHS_AHEAD = 6;/);
    assert.deepEqual(["2026-12-30", "2026-08-31", "2027-08-31", "2026-01-15"].map(lastTrialDay), ["2027-06-30", "2027-02-28", "2028-02-29", "2026-07-15"]);
});

test("garanti formunun sınırları ve vurguladığı günler sunucuyla aynıdır", () => {
    assert.equal(LEGAL_MONTHS, Number(read("app/Models/Warranty.php").match(/LEGAL_MONTHS = (\d+);/)[1]));
    assert.equal(MAX_NAME, Number(read("app/Http/Requests/Web/SaveWarrantyForm.php").match(/'seller' => \[.*'max:(\d+)'\]/)[1]));
    const web = [...read("resources/views/warranties/partials/item.blade.php").matchAll(/=> \[\$\w+Until, (\d+),/g)].map((m) => m[1]);
    assert.deepEqual([...read("mobile/src/app/(uygulama)/garantiler.tsx").matchAll(/soon=\{(\d+)\}/g)].map((m) => m[1]), web);
});

test("borçtan çıkış planı: borcu olan TL kartlar, limiti bilinmeyen ayrı; boş oran gönderilmez", () => {
    const card = (account_id, change = {}) => ({ account_id, currency: "TRY", debt_minor: 100, pending_installments_minor: 0, limit_minor: 5000, ...change });
    const cards = [card(1), card(2, { limit_minor: null }), card(3, { currency: "USD" }), card(4, { debt_minor: 0 }), card(5, { debt_minor: 0, pending_installments_minor: 50 })];
    const { ready, withoutLimit } = payoffCards(cards);
    assert.deepEqual([ready.map((c) => c.account_id), withoutLimit.map((c) => c.account_id)], [[1, 5], [2]]);
    assert.deepEqual(ratesBody({ 1: "3,58", 2: " ", 5: "0" }), [{ account_id: 1, rate: "3.58" }, { account_id: 5, rate: "0" }]);
});

test("yakıt alanları yerel yazımdan çevrilir, araç seçilmezse yakıt bilgisi kaldırılır", () => {
    assert.deepEqual(fuelBody({ vehicle: 3, km: "45.230", litres: "38,45", full: true }), { fuel_vehicle_id: 3, fuel_km: "45230", fuel_litres: "38.45", fuel_full: true });
    assert.deepEqual(fuelBody({ vehicle: 3, km: " ", litres: "", full: false }), { fuel_vehicle_id: 3, fuel_km: null, fuel_litres: null, fuel_full: false });
    assert.deepEqual(fuelBody({ vehicle: 0, km: "45230", litres: "38", full: true }), { fuel_vehicle_id: null });
});

test("kira beyanının sabitleri sunucuyla aynıdır, iki yöntemin farkı kuruştur", () => {
    const model = read("app/Models/RentalHomeExpense.php");
    const kinds = model.match(/KINDS = \[(.*?)\];/s)[1].replace("self::PRICE_SHARE", `'${model.match(/PRICE_SHARE = '(\w+)'/)[1]}'`);
    assert.deepEqual([...rentTax.KINDS], [...kinds.matchAll(/'(\w+)'/g)].map((m) => m[1]));
    assert.deepEqual([...rentTax.QUESTIONS], [...read("app/Models/RentTaxAnswer.php").match(/QUESTIONS = \[(.*?)\];/)[1].matchAll(/'(\w+)'/g)].map((m) => m[1]));
    assert.equal(rentTax.FIRST_YEAR, Number(read("app/Domain/Rent/RentTax.php").match(/FIRST_YEAR = (\d+);/)[1]));
    assert.equal(rentTax.MAX_NAME, Number(read("app/Http/Requests/Web/SaveRentalHomeForm.php").match(/'name' => \[.*'max:(\d+)'/)[1]));
    assert.equal(rentTax.MAX_NOTE, Number(read("app/Http/Requests/Rent/SaveRentExpenseRequest.php").match(/'note' => \[.*'max:(\d+)'/)[1]));
    assert.deepEqual([rentTax.savedByReal({ lump: { tax: "41840.00" }, real: { tax: "32780.50" } }), rentTax.savedByReal({ lump: { tax: "1.00" }, real: null })], [905950, null]);
});

test("araç formunun alanları ve vurguladığı günler sunucuyla aynıdır", () => {
    assert.equal(vehicle.MAX_NAME, Number(read("app/Http/Requests/Vehicle/SaveVehicleRequest.php").match(/'name' => \[.*'max:(\d+)'/)[1]));
    assert.equal(vehicle.SOON, Number(read("resources/views/vehicles/partials/item.blade.php").match(/\$left <= (\d+)/)[1]));
    assert.deepEqual([...vehicle.DATES], [...read("app/Models/Vehicle.php").matchAll(/'(\w+_on)' => Deadlines::/g)].map((m) => m[1]));
});
