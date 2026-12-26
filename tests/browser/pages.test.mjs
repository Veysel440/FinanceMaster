// Bütün sayfalar, örnek verili demo hesabıyla: taşma, konsol hatası, adsız denetim, yinelenen kimlik.
// Kullanım: BASE_URL=http://localhost:8000 npm run test:browser (sunucuda DEMO_MODE=true)
// Demo girişi IP başına 10 dakikada 3'tür ve iki dosya birlikte 3 kez girer: yinelemeden önce önbelleği boşaltın.
import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { auditPage } from './audit.mjs';
import { launch } from './chrome.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8000';
const PAGES = [
    '/', '/transactions', '/transactions/yeni', '/accounts', '/budgets', '/goals', '/recurring', '/subscriptions', '/calendar', '/cashflow',
    '/net-worth', '/scenarios', '/reports', '/year-review', '/inflation', '/debts', '/debts/fazladan', '/debts/kredi/yeni', '/portfolio', '/rates',
    '/settings', '/notifications', '/profile', '/sms', '/import', '/cards', '/cards/dene', '/rules', '/categories', '/expense-classes', '/gizlilik',
    '/spending-plan', '/emergency-fund', '/financial-health', '/insights', '/projects', '/stocks', '/stocks?q=YENIH', '/stocks/hesap', '/stocks/kavramlar',
];
let browser;
before(async () => { browser = await launch(); });
after(() => browser?.close());

for (const locale of ['tr', 'en']) {
    test(`sayfalar ${locale} dilinde bütün genişliklerde düzgün`, { timeout: 180000 }, async () => {
        const page = await browser.page({ base });
        await page.goto('/login');
        await page.submit('form[action$="/demo"]');
        await page.goto('/settings');
        await page.submit('form[action$="/settings"]', { locale });
        const pages = [...PAGES];
        for (const [list, pattern] of [['/goals', '/goals/\\d+$'], ['/debts', '/debts/(kredi/)?\\d+$'], ['/net-worth', '/net-worth/\\d+$'], ['/accounts', '/mutabakat$'], ['/scenarios', '/scenarios/\\d+$'], ['/projects', '/projects/\\d+$'], ['/portfolio', '/stocks/(\\d+|fiyatlar)$'], ['/transactions', '/transactions/\\d+/iade$']]) {
            await page.goto(list);
            pages.push(...await page.run((p) => [...new Set([...document.querySelectorAll('main a[href]')].map((a) => new URL(a.href).pathname).filter((h) => new RegExp(p).test(h)))].slice(0, 2), pattern));
        }
        pages.push(...pages.filter((p) => /^\/projects\/\d+$/.test(p)).slice(0, 1).map((p) => p + '/islemler'));
        pages.push(...pages.filter((p) => /^\/stocks\/\d+$/.test(p)).slice(0, 1).flatMap((p) => ['elimde', 'satis', 'bolunme', 'temettu', 'fiyat', 'seviye', 'hak-kullan', 'hak-sat'].map((form) => `${p}?islem=${form}&hepsi=1`)));
        const problems = [];
        for (const path of pages) problems.push(...await auditPage(page, path, locale));
        assert.deepEqual(problems, []);
    });
}
