// Senaryo alanları ve proje/senaryo grafikleri: sunucudaki kurallarla aynı kalmalı.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { dayChart, heatLevel } from "../src/utils/chart.ts";
import { copyableBudgets, daysUntilNext, PERIOD_SHIFTS } from "../src/utils/budgetPeriod.ts";
import { EXPENSE_CLASSES, EXPENSE_GROUPS } from "../src/utils/expenses.ts";
import { notificationScreen } from "../src/utils/notificationScreen.ts";
import { HEALTH_AMOUNTS, HEALTH_SCREENS, INSIGHT_GROUPS, insightText, incomeRules, MAX_PLAN_DAYS, planAccounts, PLAN_SOURCES } from "../src/utils/planning.ts";
import { busiestWeek } from "@shared/utils/calendar.ts";
import { customRange } from "../src/utils/report.ts";
import { APPLY_LIMIT, MATCH_TYPES } from "../src/utils/rules.ts";
import { IMPORTANCES, USAGES } from "../src/utils/subscriptions.ts";
import { nextStep, STEPS, stepsDone } from "../src/utils/welcome.ts";
import { KIND_FIELDS, KINDS, monthlyRows, TEMPLATE_FIELDS, TEMPLATES } from "../src/utils/scenario.ts";

const php = (path) => readFileSync(new URL(`../../app/${path}`, import.meta.url), "utf8");
const words = (text) => [...text.matchAll(/'([a-z_]+)'/g)].map((m) => m[1]);

test("senaryo değişikliğinin türleri ve alanları sunucuyla aynıdır", () => {
    const source = php("Services/Planning/Scenarios/ChangeKind.php");
    const cases = new Map([...source.matchAll(/case (\w+) = '(\w+)';/g)].map((m) => [m[1], m[2]]));
    assert.deepEqual(KINDS, [...cases.values()]);
    // Metodun gövdesinde adı geçen türler.
    const named = (method) => [...source.split(`function ${method}(`)[1].split("\n    }")[0].matchAll(/self::(\w+)/g)].map((m) => cases.get(m[1])).filter(Boolean);
    const signed = named("sign");
    const having = (field) => KINDS.filter((k) => KIND_FIELDS[k].includes(field)).sort();
    assert.deepEqual(having("rule"), named("needsRule").sort());
    assert.deepEqual(having("percent"), named("needsPercent").sort());
    assert.deepEqual(having("amount"), [...signed, ...named("needsAmount")].sort());
    assert.deepEqual(having("months"), KINDS.filter((k) => !named("isOnce").includes(k)).sort());
});

test("ilk kullanımın adımları ve ne zaman tamam sayıldıkları sunucuyla aynıdır", () => {
    assert.deepEqual([...STEPS], words(php("Http/Controllers/Web/WelcomeController.php").match(/const STEPS = \[(.*?)\];/)[1]));
    assert.deepEqual(STEPS.map(nextStep), ["account", "entry", "budget", null]);
    const empty = { saved: [], accounts: 0, hasEntry: false, hasBudget: false };
    assert.deepEqual(stepsDone(empty), { currency: false, account: false, entry: false, budget: false });
    assert.deepEqual(stepsDone({ ...empty, saved: ["currency", "account"] }), { currency: true, account: true, entry: false, budget: false });
    // Hesabı olan, birimini de seçmiş sayılır.
    assert.deepEqual(stepsDone({ ...empty, accounts: 1 }), { currency: true, account: true, entry: false, budget: false });
});

test("kopyalanacak bütçeler: önceki dönemde olup seçilen dönemde olmayan kategoriler", () => {
    const budgets = [["2026-12-01", 1], ["2026-12-01", 2], ["2027-01-01", 2], ["2026-11-01", 9]].map(([month, category_id]) => ({ month, category_id }));
    assert.equal(copyableBudgets(budgets, "2027-01"), 1);
    assert.equal(copyableBudgets(budgets, "2026-12"), 1);
    assert.equal(copyableBudgets(budgets, "2027-02"), 1);
    assert.equal(copyableBudgets(budgets, "2027-03"), 0);
});

test("senaryo şablonları ve sordukları alanlar sunucuyla aynıdır", () => {
    const source = php("Services/Planning/Scenarios/Scenarios.php");
    assert.deepEqual(TEMPLATES, words(source.match(/const TEMPLATES = \[(.*?)\];/s)[1]));
    const fields = Object.fromEntries([...source.match(/const TEMPLATE_FIELDS = \[(.*?)\n {4}\];/s)[1].matchAll(/'(\w+)' => \[(.*?)\]/g)].map((m) => [m[1], words(m[2])]));
    assert.deepEqual(TEMPLATE_FIELDS, { blank: [], ...fields });
});

test("aylık tablo: aynı gün, o ay o gün yoksa ayın sonu", () => {
    const days = (start, count) => Array.from({ length: count }, (_, i) => ({ date: new Date(Date.UTC(2027, start[0] - 1, start[1] + i)).toISOString().slice(0, 10) }));
    assert.deepEqual(monthlyRows(days([1, 31], 91)).map((p) => p.date), ["2027-01-31", "2027-02-28", "2027-03-31", "2027-04-30"]);
    assert.deepEqual(monthlyRows(days([1, 15], 60)).map((p) => p.date), ["2027-01-15", "2027-02-15", "2027-03-15"]);
    assert.deepEqual(monthlyRows([]), []);
});

test("iki çizgi aynı eksende çizilir ve eksen ikisini de kapsar", () => {
    const chart = dayChart([[0, 100_00], [-50_00, 20_00]], 100, 50);
    assert.ok(chart.ticks[0] <= -50_00 && chart.ticks.at(-1) >= 100_00);
    assert.ok(chart.y(100_00) < chart.y(20_00) && chart.y(20_00) < chart.y(-50_00));
    assert.match(chart.line([0, 100_00]), /^M0\.0,[\d.]+L100\.0,[\d.]+$/);
});

test("her bildirimin adresi telefondaki bir ekranı açar", () => {
    const folder = new URL("../../app/Notifications/", import.meta.url);
    const urls = readdirSync(folder).flatMap((f) => [...readFileSync(new URL(f, folder), "utf8").matchAll(/'url' => '([^']+)'/g)].map((m) => (m[1].endsWith("/") ? `${m[1]}7` : m[1])));
    assert.ok(urls.length >= 8);
    for (const url of urls) {
        const { pathname } = notificationScreen(url) ?? assert.fail(url);
        assert.ok(["", "(defter)/"].some((group) => existsSync(new URL(`../src/app/(uygulama)/${group}${pathname.slice(1)}.tsx`, import.meta.url))), pathname);
    }
    assert.deepEqual(notificationScreen("/projects/12"), { pathname: "/proje", params: { id: "12" } });
    assert.deepEqual([null, "", "/projects/x", "https://kotu.example/budgets", "/toString"].map(notificationScreen), [null, null, null, null, null]);
});

const screenExists = (pathname) => ["", "(defter)/"].some((group) => existsSync(new URL(`../src/app/(uygulama)/${group}${pathname.slice(1)}.tsx`, import.meta.url)));

test("plan, sağlık ve içgörü seçenekleri sunucuyla aynıdır", () => {
    const setting = php("Models/SpendingPlanSetting.php");
    assert.deepEqual(PLAN_SOURCES, words(setting.match(/SOURCES = \[(.*?)\]/)[1]));
    assert.equal(MAX_PLAN_DAYS, Number(setting.match(/MAX_DAYS = (\d+)/)[1]));
    assert.deepEqual(INSIGHT_GROUPS, words(php("Domain/Insight/InsightType.php").match(/GROUPS = \[(.*?)\]/)[1]));
    assert.deepEqual(HEALTH_AMOUNTS, words(php("Http/Resources/Health/FinancialHealthResource.php").match(/AMOUNTS = \[(.*?)\]/)[1]));
    const links = php("Http/Controllers/Web/FinancialHealthController.php").match(/LINKS = \[(.*?)\];/s)[1];
    assert.deepEqual(Object.keys(HEALTH_SCREENS), [...links.matchAll(/'(\w+)' =>/g)].map((m) => m[1]));
    for (const screen of Object.values(HEALTH_SCREENS)) assert.ok(screenExists(screen), screen);
});

test("içgörünün her bağlantısı telefondaki bir ekranı açar", () => {
    const pages = [...new Set([...php("View/InsightText.php").matchAll(/route\('([a-z-]+)\.index'/g)].map((m) => `/${m[1]}`))];
    assert.ok(pages.length >= 10);
    for (const page of pages) assert.ok(screenExists((notificationScreen(page) ?? assert.fail(page)).pathname), page);
    for (const page of ["/profile", "/settings", "/rates", "/stocks", "/year-review"]) assert.ok(screenExists((notificationScreen(page) ?? assert.fail(page)).pathname), page);
    assert.deepEqual(notificationScreen("/scenarios?sablon=cut_spending"), { pathname: "/senaryolar" });
});

test("kural, abonelik, gider sınıfı ve bütçe dönemi seçenekleri sunucuyla aynıdır", () => {
    const list = (path, name) => words(php(path).match(new RegExp(`${name} = \\[(.*?)\\]`))[1]);
    assert.deepEqual([...USAGES], list("Models/SubscriptionDetail.php", "USAGES"));
    assert.deepEqual([...IMPORTANCES], list("Models/SubscriptionDetail.php", "IMPORTANCES"));
    assert.deepEqual([...PERIOD_SHIFTS], list("Domain/Budget/BudgetPeriods.php", "SHIFTS"));
    const rule = php("Models/TransactionRule.php");
    const values = new Map([...rule.matchAll(/const (\w+) = '(\w+)';/g)].map((m) => [m[1], m[2]]));
    assert.deepEqual([...MATCH_TYPES], [...rule.match(/MATCH_TYPES = \[(.*?)\]/)[1].matchAll(/self::(\w+)/g)].map((m) => values.get(m[1])));
    assert.equal(APPLY_LIMIT, Number(php("Actions/Rules/SaveTransactionRule.php").match(/APPLY_LIMIT = (\d+)/)[1]));
    assert.deepEqual([...EXPENSE_CLASSES], [...php("Domain/Expense/ExpenseClass.php").matchAll(/case \w+ = '(\w+)';/g)].map((m) => m[1]));
    const texts = JSON.parse(readFileSync(new URL("../src/messages/server.tr.json", import.meta.url), "utf8"));
    assert.deepEqual([...EXPENSE_GROUPS], Object.keys(texts.expenses.groups));
});

test("gizlilik modunda içgörünün tutarı ve yüzdesi yazılmaz, tarihi ve adedi kalır", () => {
    const tr = "Haziran ayında ₺7.000,00 harcandı; ortalama ₺4.000,00. Fark %75. 7 Ocak gününe kadar 3 ödeme var.";
    assert.equal(insightText(tr, true), "Haziran ayında ₺••• harcandı; ortalama ₺•••. Fark %•••. 7 Ocak gününe kadar 3 ödeme var.");
    assert.equal(insightText("About 75% of $1,250.00", true), "About •••% of $•••");
    assert.equal(insightText(tr, false), tr);
});

test("plana kart ve kapalı hesap, gelir gününe yıllık ya da durdurulmuş gelir girmez", () => {
    const account = (id, over) => ({ id, currency: "TRY", type: "bank", archived: false, ...over });
    const accounts = [account(1), account(2, { type: "credit_card" }), account(3, { currency: "USD" }), account(4, { archived: true })];
    assert.deepEqual(planAccounts(accounts, "TRY").map((a) => a.id), [1]);
    const rule = (id, over) => ({ id, type: "income", currency: "TRY", frequency: "monthly", paused: false, next_run_on: "2027-01-05", account_id: 1, amount: "100.00", ...over });
    const rules = [rule(1), rule(2, { amount: "900.00", frequency: "weekly" }), rule(3, { frequency: "yearly" }), rule(4, { paused: true }), rule(5, { next_run_on: null }), rule(6, { account_id: 4 }), rule(7, { type: "expense" }), rule(8, { currency: "USD" })];
    assert.deepEqual(incomeRules(rules, accounts, "TRY").map((r) => r.id), [2, 1]);
});

test("yeni döneme kalan gün bugünü de sayar", () => {
    assert.equal(daysUntilNext("2026-12-30", "2026-12-30"), 1);
    assert.equal(daysUntilNext("2026-12-30", "2027-01-24"), 26);
});

test("raporun özel aralığı sunucunun sınırını aşmaz", () => {
    const limit = Number(php("Http/Requests/Report/PeriodReportRequest.php").match(/MAX_CUSTOM_DAYS = (\d+)/)[1]);
    const { from, to } = customRange("2025-01-01", "2026-12-30");
    assert.equal((Date.parse(to) - Date.parse(from)) / 86_400_000 + 1, limit);
    assert.deepEqual(customRange("2026-12-20", "2026-12-10"), { from: "2026-12-20", to: "2026-12-20" });
    assert.deepEqual(customRange("2026-12-01", "2026-12-10"), { from: "2026-12-01", to: "2026-12-10" });
});

test("ısı haritasının tonu sunucudakiyle aynı: tavan alınır", () => {
    // MonthOverview::days: intdiv(tutar * 4 + enYüksek - 1, enYüksek)
    assert.deepEqual([0, 1, 250, 251, 500, 751, 1000, -50].map((minor) => heatLevel(minor, 1000)), [0, 1, 1, 2, 2, 4, 4, 0]);
    assert.equal(heatLevel(0, 0), 0);
});

test("en yoğun hafta sunucudakiyle aynı bulunur", () => {
    // Veri CalendarPageTest::test_grid_starts_on_monday_and_finds_busiest_week ile aynı.
    const event = (date, amount, kind = "recurring", currency = "TRY", type = "expense") => ({ date, amount, kind, currency, type });
    const events = [
        event("2026-12-15", "10.00"), event("2026-12-22", "7.00", "installment"), event("2026-12-24", "7.00"),
        event("2026-12-02", "999.99"), event("2026-12-16", "999.99", "card_due"), event("2026-12-17", "999.99", "goal_deadline", "TRY", null),
        event("2026-12-18", "999.99", "recurring", "USD"), event("2026-12-30", "50.00", "recurring", "TRY", "income"),
    ];
    assert.deepEqual(busiestWeek(events, "2026-12", "TRY", "2026-12-10"), { week: 3, amount: 1400 });
    assert.equal(busiestWeek(events, "2026-12", "EUR", "2026-12-10"), null);
});
