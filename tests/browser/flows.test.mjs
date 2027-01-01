// Kritik akışlar gerçek tarayıcıda, gerçek formlarla. Adımlar aynı kullanıcıyla sırayla çalışır.
// Kullanım: BASE_URL=http://localhost:8000 npm run test:browser (yalnızca geliştirme ya da test kurulumunda)
import assert from 'node:assert/strict';
import { createHmac, randomBytes } from 'node:crypto';
import { after, before, test } from 'node:test';
import { auditPage } from './audit.mjs';
import { launch } from './chrome.mjs';

const base = process.env.BASE_URL ?? 'http://localhost:8000';
const day = (offset = 0) => new Date(Date.now() + 3 * 3600e3 + offset * 864e5).toISOString().slice(0, 10);
const secret = () => `Aa1!${randomBytes(12).toString('hex')}`;
const user = { email: `tarayici-${randomBytes(5).toString('hex')}@example.test`, password: secret() };
const LONG = 'Çok Uzun Adlı Birikim ve Günlük Harcama Hesabı Şubesi 12345';
let browser, page;

before(async () => { browser = await launch(); page = await browser.page({ base }); });
after(() => browser?.close());

/** Formu gönderir; doğrulama hatası dönerse testi o hatayla durdurur. */
async function submit(form, values) {
    await page.submit(form, values);
    const errors = await page.run(() => [...document.querySelectorAll('[role=alert]')].map((e) => e.innerText.trim()).filter(Boolean));
    assert.deepEqual(errors, [], `${form} hata verdi`);
}
const see = async (...texts) => {
    const body = (await page.text()).replaceAll('\u00a0', ' ');
    for (const t of texts) assert.ok(body.includes(t), `"${t}" görünmüyor: ${await page.run(() => location.pathname)}\n${body.slice(0, 700)}`);
};
const link = (pattern) => page.run((p) => [...document.querySelectorAll('main a[href]')].map((a) => a.getAttribute('href')).map((h) => h.replace(location.origin, '')).find((h) => new RegExp(p).test(h)), pattern);
const totp = (key) => {
    const bits = [...key.replace(/[\s=]/g, '')].map((c) => 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567'.indexOf(c).toString(2).padStart(5, '0')).join('');
    const counter = Buffer.alloc(8);
    counter.writeBigUInt64BE(BigInt(Math.floor(Date.now() / 30000)));
    const h = createHmac('sha1', Buffer.from(bits.match(/.{8}/g).map((b) => parseInt(b, 2)))).update(counter).digest();
    return String((h.readUInt32BE(h[19] & 15) & 0x7fffffff) % 1e6).padStart(6, '0');
};
/** Alpine'in odağı bir sonraki turda taşımasını bekler. */
const settle = () => page.run(() => new Promise((resolve) => { setTimeout(resolve, 300); }));
async function login(target = page) {
    await target.goto('/login');
    await target.submit('form[action$="/login"]', { email: user.email, password: user.password });
}

test('kritik akışlar', { timeout: 300000 }, async (t) => {
    const step = (name, fn) => t.test(name, fn);

    await step('kayıt, çıkış, giriş', async () => {
        await page.goto('/register');
        await submit('form[action$="/register"]', { name: 'Tarayıcı Testi', email: user.email, password: user.password, password_confirmation: user.password });
        await page.submit('form[action$="/logout"]');
        await login();
        assert.equal(await page.run(() => document.querySelectorAll('form[action$="/logout"]').length > 0), true);
    });

    await step('hesaplar', async () => {
        for (const a of [
            { name: LONG, type: 'bank', currency: 'TRY', opening_balance: '100.000,00' },
            { name: 'Birikim', type: 'bank', currency: 'TRY', opening_balance: '999.999.999,99' },
            { name: 'Kart', type: 'credit_card', currency: 'TRY', statement_day: '5', payment_due_days: '10', credit_limit: '50.000' },
        ]) {
            await page.goto('/accounts');
            await submit('form[action$="/accounts"]', a);
        }
        await see(LONG, '999.999.999,99');
    });

    await step('gelir, bölünmüş gider ve transfer', async () => {
        await page.goto('/transactions/yeni');
        await submit('form[action$="/transactions"]', { type: 'income', account_id: LONG, amount: '10.000,10', category_id: 'Maaş', date: day(), description: 'Maaş' });
        await page.goto('/transactions/yeni');
        await submit('form[action$="/transactions"]', { type: 'expense', account_id: LONG, amount: '300,30', category_id: 'Market', date: day(), 'splits[0][category_id]': 'Fatura', 'splits[0][amount]': '100,10', description: 'Bölünmüş alışveriş' });
        await page.goto('/transactions');
        await see('Bölünmüş alışveriş', '300,30', '10.000,10');
        await page.goto('/accounts');
        await submit('form[action$="/transfers"]', { from_account_id: LONG, to_account_id: 'Birikim', amount: '1.000,00', date: day() });
        await page.goto('/accounts');
        await see('108.699,80');
    });

    await step('döviz bozdurma: giren tutar yalnızca farklı birimde sorulur', async () => {
        await page.goto('/accounts');
        await submit('form[action$="/accounts"]', { name: 'Dolar', type: 'bank', currency: 'USD', opening_balance: '500,00' });
        await page.goto('/accounts');
        const asked = (from, to) => page.run((names) => {
            const form = document.querySelector('form[action$="/transfers"]');
            for (const [field, name] of Object.entries(names)) {
                const select = form.elements[field];
                select.value = [...select.options].find((o) => o.text.startsWith(name)).value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            return new Promise((resolve) => { setTimeout(() => resolve(form.elements.to_amount.checkVisibility() && !form.elements.to_amount.disabled), 300); });
        }, { from_account_id: from, to_account_id: to });
        assert.equal(await asked(LONG, 'Birikim'), false);
        assert.equal(await asked('Dolar', 'Birikim'), true);
        await submit('form[action$="/transfers"]', { from_account_id: 'Dolar', to_account_id: 'Birikim', amount: '100,00', to_amount: '4.125,00', date: day() });
        await page.goto('/accounts');
        await see('1 USD = 41,2500 TRY', '$400,00');
        // Sonraki adımlar aynı bakiyelerle sürer.
        await page.submit('form[action*="/transfers/"]');
        await see('$500,00');
    });

    await step('geçmiş işlem projeye topluca bağlanır', async () => {
        await page.goto('/projects');
        await submit('form[action$="/projects"]', { name: 'Tadilat', kind: 'limited' });
        const project = await page.run(() => location.pathname);
        await page.goto(`${project}/islemler?type=expense`);
        await page.run(() => document.querySelector('[x-data="checkAll"] button[type=button]').click());
        assert.equal(await page.run(() => [...document.querySelectorAll('[name="transaction_ids[]"]')].every((box) => box.checked)), true);
        await submit(`form[method="POST"][action$="${project}/islemler"]`, {});
        await see('1 işlem projeye bağlandı.', '300,30');
        await page.goto(`/projects?duzenle=${project.split('/').pop()}`);
        await submit(`form[action$="${project}"].space-y-4`, { ends_on: day(9), budget: '1.300,30', budget_currency: 'TRY' });
        await see('1.000,00 kaldı', '10 gün var. Günde en çok ₺100,00 harcarsanız bütçede kalırsınız.');
    });

    await step('bütçe ve devir', async () => {
        await page.goto('/budgets');
        await submit('form[action$="/budgets"]', { category_id: 'Market', amount: '1.000', month: day().slice(0, 7) });
        await page.goto(await link('duzenle='));
        await submit('form#devir', { mode: 'surplus', starts: day().slice(0, 7) });
        await page.goto('/budgets');
        await see('200,20');
    });

    await step('hedef ve otomatik birikim', async () => {
        await page.goto('/goals');
        await submit('form[action$="/goals"]', { title: 'Tatil', target_amount: '20.000', end_date: day(300) });
        await page.goto('/goals');
        const goal = await link('/goals/\\d+$');
        await page.goto(goal);
        await submit('form[action$="/katki"]', { kind: 'deposit', amount: '500', date: day() });
        await page.goto(goal);
        await submit('form[action$="/otomatik"]', { mode: 'fixed', amount: '250', day: '1', from_account_id: LONG, to_account_id: 'Birikim' });
        await page.goto(goal);
        await see('250,00', '500,00');
    });

    await step('taksit denemesi, taksit ve kredi', async () => {
        await page.goto('/cards');
        await submit('form[action$="/cards/taksit"]', { amount: '1.200', installment_count: '12', category_id: 'Market', description: 'Buzdolabı', purchase_date: day() });
        await page.goto('/cards');
        await see('Buzdolabı');
        await page.goto('/debts/kredi/yeni');
        await submit('form[action$="/debts/kredi"]', { name: 'İhtiyaç kredisi', amount: '12.000', installment: '1.100', installment_count: '12', first_due_on: day(20), account_id: LONG });
        await see('İhtiyaç kredisi', '12.000,00');
    });

    await step('kişiye borç ve ödeme', async () => {
        await page.goto('/debts');
        await submit('form[action$="/debts"]', { direction: 'lent', person: 'Elif', amount: '400', currency: 'TRY', opened_on: day(), account_id: LONG });
        await page.goto('/debts');
        await page.goto(await link('/debts/\\d+$'));
        await submit('form[action$="/odeme"]', { amount: '150', paid_on: day(), account_id: LONG });
        await see('250,00');
    });

    await step('ekstre içe aktarma ve tekrar', async () => {
        const d = day(-1).split('-').reverse().join('.');
        const csv = `Tarih;Açıklama;Tutar\n${d};KAHVE DUKKANI;-45,50\n${d};KAHVE DUKKANI;-45,50\n`;
        for (const expected of [2, 0]) {
            await page.goto('/import');
            await page.run((text) => {
                const files = new DataTransfer();
                files.items.add(new File([text], 'ekstre.csv', { type: 'text/csv' }));
                document.querySelector('input[name=file]').files = files.files;
            }, csv);
            await submit('form[action$="/import/onizleme"]', { account_id: LONG });
            const picked = await page.run(() => document.querySelectorAll('form[action$="/import/kaydet"] tbody tr:not(.text-ink-3)').length);
            assert.equal(picked, expected, 'önceden seçili satır sayısı');
            if (expected) await submit('form[action$="/import/kaydet"]', { default_category: 'Market' });
        }
        await page.goto('/transactions');
        assert.equal(await page.run(() => [...document.querySelectorAll('main a[href*="/duzenle"]')].filter((a) => a.innerText.includes('KAHVE')).length), 2);
    });

    await step('SMS', async () => {
        await page.goto('/sms');
        const [y, m, d] = day().split('-');
        await submit('form[action$="/sms/oku"]', { text: `1234 ile biten kartinizla ${d}.${m}.${y} 10:15 tarihinde MIGROS isyerinde 89,90 TL harcama yapilmistir.` });
        await see('MIGROS');
        await submit('form[action$="/sms/kaydet"]', { 'sms[0][include]': true, 'sms[0][account_id]': 'Kart', 'sms[0][category_id]': 'Market' });
        await page.goto('/transactions');
        await see('89,90');
    });

    await step('portföy ve mutabakat', async () => {
        await page.goto('/portfolio');
        await submit('form#ekle', { side: 'buy', symbol: 'gold', quantity: '2', traded_on: day(), price: '5.000', account_id: LONG });
        await see('10.000,00');
        await page.goto('/accounts');
        await page.goto(await link('mutabakat$'));
        await submit('form[action$="/mutabakat"]', { amount: '1', statement_on: day() });
        await see('1,00');
    });

    await step('nakit akışı ve senaryo', async () => {
        await page.goto('/cashflow');
        await page.goto('/scenarios');
        await submit('form[action$="/scenarios"]', { template: 'blank', name: 'Deneme' });
        await see('Deneme');
    });

    await step('veri dışa aktarma', async () => {
        await page.goto('/profile');
        const data = await page.run(async (password) => {
            const form = document.querySelector('form[action$="/profile/veriler"]');
            const body = new FormData(form);
            body.set('password', password);
            const r = await fetch(form.action, { method: 'POST', body });
            return r.json();
        }, user.password);
        assert.equal(data.version, 16);
        assert.ok(Array.isArray(data.stock_watches));
        assert.equal(JSON.stringify(data).includes(user.password), false);
    });

    await step('gizlilik modu tutarları sayfadan çıkarır', async () => {
        await page.submit('form[action$="/gizlilik-modu"]');
        for (const path of ['/', '/accounts', '/transactions', '/budgets', '/goals', '/debts', '/portfolio', '/cashflow', '/net-worth', '/reports', '/notifications']) {
            await page.goto(path);
            const html = await page.run(() => document.querySelector('main').outerHTML);
            for (const amount of ['999.999.999', '10.000,10', '300,30', '89,90', '12.000,00']) assert.equal(html.includes(amount), false, `${path}: ${amount}`);
        }
        await page.submit('form[action$="/gizlilik-modu"]');
    });

    await step('uzun ad ve büyük tutarla bütün genişlikler', async () => {
        const problems = [];
        for (const path of ['/', '/accounts', '/transactions', '/budgets', '/goals', '/debts', '/portfolio', '/cards', '/cashflow', '/net-worth', '/calendar', '/reports', '/import', '/sms']) problems.push(...await auditPage(page, path, 'tr'));
        assert.deepEqual(problems, []);
    });

    await step('klavye: içeriğe geç, mobil menü ve Escape', async () => {
        await page.resize(1280);
        await page.goto('/');
        await page.key('Tab');
        assert.equal(await page.run(() => document.activeElement.getAttribute('href')?.startsWith('#')), true, 'ilk odak içeriğe geç bağlantısı');
        await page.resize(390);
        // Yavaş çizim: menü geç görünse de odak içine girmeli.
        await page.run(() => { const raf = window.requestAnimationFrame.bind(window); window.requestAnimationFrame = (f) => setTimeout(() => raf(f), 100); });
        await page.run(() => { const b = [...document.querySelectorAll('button[aria-expanded]')].find((e) => e.offsetParent); b.focus(); b.click(); });
        await settle();
        assert.equal(await page.run(() => [...document.querySelectorAll('button[aria-expanded="true"]')].length), 1);
        assert.equal(await page.run(() => document.activeElement.closest('#mobil-menu') !== null), true, 'odak menüye girer');
        assert.equal(await page.run(() => document.documentElement.scrollWidth <= document.documentElement.clientWidth), true);
        await page.resize(360, 560);
        assert.equal(await page.run(() => document.querySelector('#mobil-menu').getBoundingClientRect().top >= 0), true, 'menü kısa ekrana sığar');
        await page.key('Tab', true);
        assert.equal(await page.run(() => document.activeElement.closest('#mobil-menu') !== null), true, 'odak menüde kalır');
        await page.key('Escape');
        assert.equal(await page.run(() => [...document.querySelectorAll('button[aria-expanded="true"]')].length), 0);
        await settle();
        assert.equal(await page.run(() => document.activeElement.hasAttribute('aria-expanded')), true, 'odak düğmeye döner');
        await page.resize(1280);
    });

    await step('arşivleme, geri alma ve onaylı silme', async () => {
        await page.goto('/accounts');
        const before = page.dialogs.length;
        await page.submit('form[data-confirm*="Birikim"]');
        assert.equal(page.dialogs.length, before + 1);
        await submit('form[action$="/restore"]');
        await page.goto('/debts');
        await page.goto(await link('/debts/\\d+$'));
        await page.submit('form[data-confirm]:not([action*="/odeme/"])');
        assert.equal(await page.run(() => location.pathname), '/debts');
        assert.equal((await page.text()).includes('Elif'), false);
    });

    await step('JavaScript kapalıyken silme ayrı sayfada onaylanır', async () => {
        await page.goto('/debts');
        const loan = await link('/debts/kredi/\\d+$');
        const html = await page.run(async (url) => {
            const doc = new DOMParser().parseFromString(await (await fetch(url)).text(), 'text/html');
            const form = [...doc.querySelectorAll('form[data-confirm]')].find((f) => new URL(f.action).pathname === new URL(url, location.origin).pathname);
            return (await fetch(url, { method: 'POST', body: new FormData(form) })).text();
        }, loan);
        assert.match(html, /name="_confirmed"/);
        await page.goto(loan);
        await see('İhtiyaç kredisi');
    });

    await step('şifre değişikliği öteki tarayıcının oturumunu kapatır', async () => {
        const other = await browser.page({ base });
        await login(other);
        const next = secret();
        await page.goto('/profile');
        await submit('form[action$="/profile/sifre"]', { current_password: user.password, password: next, password_confirmation: next });
        user.password = next;
        await other.goto('/accounts');
        assert.equal(await other.run(() => location.pathname), '/login');
        await page.goto('/accounts');
        assert.equal(await page.run(() => location.pathname), '/accounts');
    });

    await step('iki adımlı doğrulama', async () => {
        await page.goto('/profile');
        await submit('form[action$="/profile/iki-adim"]', { password: user.password });
        const key = (await page.text()).match(/\b(?:[A-Z2-7]{4} ?){8}\b/)?.[0];
        assert.ok(key, 'kurulum anahtarı görünür');
        await submit('form[action$="/iki-adim/onay"]', { code: totp(key) });
        await page.submit('form[action$="/logout"]');
        await login();
        assert.equal(await page.run(() => location.pathname), '/iki-adimli-dogrulama');
    });

    await step('demo hesabı açılır, kimlik işlemi yapamaz', async () => {
        const demo = await browser.page({ base });
        await demo.goto('/login');
        await demo.submit('form[action$="/demo"]');
        await demo.goto('/profile');
        assert.equal(await demo.run(() => document.querySelectorAll('form[action$="/profile/sifre"]').length), 0);

        // Grafiğin değerleri klavyeyle okunur; gizlilik modunda grafik hiç yoktur.
        await demo.goto('/cashflow');
        await demo.run(() => document.querySelector('[data-chart]').focus());
        const tip = () => demo.run(() => { const el = document.querySelector('[data-chart] [role=status]'); return el.hidden ? '' : el.innerText; });
        const last = await tip();
        assert.match(last, /₺[\d.]+,\d\d/);
        await demo.key('Home');
        assert.notEqual(await tip(), last);
        await demo.key('Escape');
        assert.equal(await tip(), '');
        await demo.submit('form[action$="/gizlilik-modu"]');
        await demo.goto('/cashflow');
        assert.equal(await demo.run(() => document.querySelectorAll('[data-chart]').length), 0);
        assert.deepEqual(demo.errors, []);
    });
    assert.deepEqual(page.errors, []);
});
