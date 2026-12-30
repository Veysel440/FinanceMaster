// Senaryo alanları ve proje/senaryo grafikleri: sunucudaki kurallarla aynı kalmalı.
import { test } from "node:test";
import assert from "node:assert/strict";
import { existsSync, readdirSync, readFileSync } from "node:fs";
import { dayChart } from "../src/utils/chart.ts";
import { notificationScreen } from "../src/utils/notificationScreen.ts";
import { HEALTH_AMOUNTS, HEALTH_SCREENS, INSIGHT_GROUPS, insightText, incomeRules, MAX_PLAN_DAYS, planAccounts, PLAN_SOURCES } from "../src/utils/planning.ts";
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

test("içgörünün bağlantısı telefondaki ekranı açar; telefonda olmayan sayfaya bağlantı verilmez", () => {
    const pages = [...new Set([...php("View/InsightText.php").matchAll(/route\('([a-z-]+)\.index'/g)].map((m) => `/${m[1]}`))];
    assert.ok(pages.length >= 10);
    const missing = pages.filter((page) => {
        const screen = notificationScreen(page);
        if (screen) assert.ok(screenExists(screen.pathname), page);
        return screen === null;
    });
    assert.deepEqual(missing.sort(), ["/expense-classes", "/subscriptions"]);
    assert.deepEqual(notificationScreen("/scenarios?sablon=cut_spending"), { pathname: "/senaryolar" });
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
