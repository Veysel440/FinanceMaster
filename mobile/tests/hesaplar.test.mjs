// Hesap ve transfer formlarının sunucuya gönderdiği gövde.
import { test } from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { ACCOUNT_TYPES, accountBody, balancesByCurrency, transferBody } from "../src/utils/account.ts";

const read = (path) => readFileSync(new URL(`../../${path}`, import.meta.url), "utf8");
const words = (text) => [...text.matchAll(/'(\w+)'/g)].map((m) => m[1]).sort();
const form = { name: " Maaş ", type: "bank", currency: "USD", opening_balance: "", card_last_four: "", statement_day: "15", payment_due_days: "10", due_shift: "after", credit_limit: "50.000,00" };

test("hesap türleri sunucudakiyle aynıdır", () => {
    assert.deepEqual(Object.keys(ACCOUNT_TYPES).sort(), words(read("app/Models/Account.php").match(/const TYPES = \[([^\]]+)\]/)[1].replace("self::CREDIT_CARD", "'credit_card'")));
});

test("kart ayarları yalnızca kartta gider; boş bakiye sıfırdır", () => {
    assert.deepEqual(accountBody(form, true), { name: "Maaş", type: "bank", opening_balance: "0", currency: "USD", card_last_four: null });
    assert.deepEqual(accountBody({ ...form, type: "credit_card", opening_balance: "-1.250,50", card_last_four: "1234", payment_due_days: " " }, true), {
        name: "Maaş", type: "credit_card", opening_balance: "-1250.50", currency: "USD", card_last_four: "1234", statement_day: "15", payment_due_days: null, due_shift: "after", credit_limit: "50000.00",
    });
});

test("düzeltmede para birimi gönderilmez: sunucu reddeder", () => {
    assert.ok(!("currency" in accountBody(form, false)));
    assert.match(read("app/Http/Requests/Account/UpdateAccountRequest.php"), /'currency' => \['prohibited'\]/);
});

test("giren tutar yalnızca para birimleri farklıysa gider", () => {
    const [lira, savings, dollar] = [{ id: 1, currency: "TRY" }, { id: 2, currency: "TRY" }, { id: 3, currency: "USD" }];
    const fields = { amount: "4.250,00", received: "100,5", date: "2026-12-27", note: " " };
    assert.deepEqual(transferBody(lira, dollar, fields), { from_account_id: 1, to_account_id: 3, amount: "4250.00", to_amount: "100.5", date: "2026-12-27", description: null });
    // Alıcı değiştirilince alanda kalan eski tutar gönderilmez.
    assert.equal(transferBody(lira, savings, fields).to_amount, null);
});

test("bakiyeler para birimine göre ayrı toplanır, kuruş kaybolmaz", () => {
    const accounts = [["TRY", "0.10"], ["USD", "5.00"], ["TRY", "0.20"], ["TRY", "-1.00"]].map(([currency, balance]) => ({ currency, balance }));
    assert.deepEqual(balancesByCurrency(accounts), [["TRY", -70], ["USD", 500]]);
    assert.deepEqual(balancesByCurrency([]), []);
});
