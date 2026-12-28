// SMS ve ekstre: kullanıcının seçimi ile sunucuya giden gövde.
import { test } from "node:test";
import assert from "node:assert/strict";
import { initialPicks } from "@shared/utils/importPicks.ts";
import { importBody, importPlan } from "../src/utils/importBody.ts";
import { actionOf, missingOf, smsBody, startPick } from "../src/utils/sms.ts";

const sms = (over = {}) => ({
    index: 0, status: "ready", reason: null, class: "purchase", action: "record", missing: [], type: "expense", amount: "245.90", currency: "TRY", amount_index: 0,
    amounts: [{ index: 0, amount: "245.90", currency: "TRY", excluded: false }, { index: 1, amount: "9000.00", currency: "TRY", excluded: true }],
    account_id: 3, category_id: 5, project_id: null, description: "MARKET", merchants: [], merchant_group: null, date: "2026-12-20", possible_duplicate: false,
    recurring: null, expected: null, reversal_of: null, installment_count: null, ...over,
});

test("SMS: olası tekrar seçili gelmez, işlem olmayan SMS hiç gönderilmez", () => {
    const action = (item) => actionOf(item, startPick(item));
    assert.equal(action(sms()), "record");
    assert.equal(action(sms({ possible_duplicate: true })), null);
    assert.equal(action(sms({ status: "needs_input" })), null);
    for (const status of ["duplicate", "ignored", "rejected"]) assert.equal(actionOf(sms({ status }), { ...startPick(sms({ status })), include: true }), null, status);
});

test("SMS: düzenli kayıtla farklı tutarda eşleşirse kullanıcı seçer", () => {
    const item = sms({ recurring: { transaction_id: 41, date: "2026-12-19", description: "İnternet", amount: "200.00" } });
    const pick = startPick(item);
    assert.equal(actionOf(item, pick), null);
    assert.equal(actionOf(item, { ...pick, answer: "skip" }), null);
    const correct = smsBody(item, { ...pick, answer: "correct" }, "metin", true);
    assert.deepEqual([correct.action, correct.transaction_id, correct.amount_index, "project_id" in correct], ["correct", 41, 0, false]);
    const record = smsBody(item, { ...pick, answer: "record" }, "metin", true);
    assert.deepEqual([record.action, "transaction_id" in record, record.project_id], ["record", false, null]);
    // Kaydın kategorisi zaten vardır: düzeltmede sorulmaz.
    assert.deepEqual(missingOf(item, { ...pick, answer: "correct", category: null }, "TRY"), []);
    assert.deepEqual(missingOf(item, { ...pick, answer: "record", category: null }, "TRY"), ["category"]);
});

test("SMS: eksikler sunucunun kurallarıyla bulunur", () => {
    const item = sms();
    const pick = startPick(item);
    assert.deepEqual(missingOf(item, pick, "TRY"), []);
    assert.deepEqual(missingOf(item, pick, undefined), ["account"]);
    assert.deepEqual(missingOf(item, pick, "USD"), ["currency"]);
    assert.deepEqual(missingOf(item, { ...pick, manual: "7,50" }, "USD"), []);
    assert.deepEqual(missingOf(item, { ...pick, type: null, category: null, amountIndex: null }, "TRY"), ["category", "type", "amount"]);
    assert.deepEqual(missingOf(sms({ action: "reverse" }), { ...pick, category: null }, "TRY"), []);
});

test("SMS: beklenen ödeme, proje, iptal ve elle tutar gövdeye doğru girer", () => {
    const expected = { rule_id: 8, date: "2026-12-21", description: "Kira", amount: "100.00", amount_varies: false };
    const item = sms({ expected });
    const pick = startPick(item);
    const body = smsBody(item, { ...pick, manual: "1.234,5", description: "  " }, "metin", true);
    assert.deepEqual([body.recurring_rule_id, body.recurring_occurrence_on, body.amount, "amount_index" in body, body.description, body.project_id], [8, "2026-12-21", "1234.5", false, null, null]);
    assert.equal("recurring_rule_id" in smsBody(item, { ...pick, link: false }, "metin", true), false);
    // Projesi olmayan kullanıcıda karşılanan ödemenin projesi geçerli kalsın diye alan hiç gönderilmez.
    assert.equal("project_id" in smsBody(item, pick, "metin", false), false);
    assert.equal(smsBody(item, { ...pick, project: 6 }, "metin", true).project_id, 6);

    const cancelled = sms({ action: "reverse", reversal_of: { transaction_id: 77, date: "2026-12-18", description: null, amount: "245.90" } });
    assert.deepEqual(smsBody(cancelled, startPick(cancelled), "metin", true), { message: "metin", action: "reverse", account_id: 3, category_id: 5, date: "2026-12-20", reversal_of: 77 });
    const plan = sms({ action: "installment", installment_count: 3, expected });
    assert.deepEqual(["project_id", "recurring_rule_id"].map((key) => key in smsBody(plan, startPick(plan), "metin", true)), [false, false]);
});

const row = (line, over = {}) => ({
    line, date: "2026-12-10", description: `Satır ${line}`, type: "expense", amount: "10.00", error: null, duplicate: false, duplicate_reason: null, uncertain: false,
    recurring: null, expected: null, installment: null, category_id: 5, project_id: null, rule_id: null, original_description: null, ...over,
});
const preview = (rows, over = {}) => ({
    headers: ["Tarih", "Tutar"], as_of: "5-9", rows, mapping: { date_column: 0, description_column: null, amount_column: 1, debit_column: null, credit_column: null, invert: false },
    template: { source: "guess", id: null, name: "Tahmin" }, ...over,
});
const start = (rows, over = {}) => ({ picks: initialPicks(rows), answers: {}, unlinked: new Set(), defaultCategory: "", ...over });

test("ekstre: tekrar, belirsiz ve okunamayan satır kendiliğinden gitmez; eksikler sayılır", () => {
    const recurring = { transaction_id: 41, date: "2026-12-09", description: "İnternet", amount: "8.00" };
    const rows = [row(1), row(2, { duplicate: true, duplicate_reason: "same_day" }), row(3, { uncertain: true }), row(4, { error: "date_invalid", date: null }), row(5, { category_id: null }), row(6, { duplicate: true, duplicate_reason: "recurring", recurring })];
    const plan = importPlan(rows, start(rows));
    assert.deepEqual([plan.add.map((r) => r.line), plan.correct.length, plan.missingCategory, plan.unanswered, plan.uncertainSkipped], [[1, 5], 0, 1, 1, 1]);
    const answered = (answer) => importPlan(rows, start(rows, { answers: { 6: answer }, defaultCategory: "9" }));
    assert.deepEqual(["add", "correct", "skip"].map((a) => [answered(a).add.length, answered(a).correct.length, answered(a).unanswered, answered(a).missingCategory]), [[3, 0, 0, 0], [2, 1, 0, 0], [2, 0, 0, 0]]);
});

test("ekstre: gövde satırları, düzeltmeleri, beklenen ödemeyi ve şablonu taşır", () => {
    const recurring = { transaction_id: 41, date: "2026-12-09", description: "İnternet", amount: "8.00" };
    const expected = { rule_id: 8, date: "2026-12-11", description: "Kira", amount: "10.00", amount_varies: false };
    const rows = [row(1, { expected, project_id: 6 }), row(2, { category_id: null, expected }), row(3, { recurring, duplicate: true, amount: "12.00" })];
    const body = importBody(3, preview(rows), start(rows, { answers: { 3: "correct" }, unlinked: new Set([2]), defaultCategory: "9" }));
    assert.deepEqual(body.rows, [
        { date: "2026-12-10", type: "expense", amount: "10.00", description: "Satır 1", category_id: 5, project_id: 6, recurring_rule_id: 8, recurring_occurrence_on: "2026-12-11" },
        { date: "2026-12-10", type: "expense", amount: "10.00", description: "Satır 2", category_id: 9 },
    ]);
    assert.deepEqual(body.recurring_updates, [{ transaction_id: 41, amount: "12.00" }]);
    assert.deepEqual([body.account_id, body.as_of, body.template.name], [3, "5-9", null]);

    const known = importBody(3, preview([row(1)], { template: { source: "user", id: 2, name: "Bankam" } }), start([row(1)]));
    assert.deepEqual([known.template.name, "recurring_updates" in known], ["Bankam", false]);
    const pdf = preview([row(1)]);
    assert.equal("template" in importBody(3, { ...pdf, mapping: { ...pdf.mapping, date_column: null } }, start([row(1)])), false);
});
