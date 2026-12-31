// Kurulu Chrome/Edge'i DevTools protokolüyle süren küçük istemci: test için ek bağımlılık ve tarayıcı indirmesi gerekmez.
import { spawn } from 'node:child_process';
import { existsSync, mkdtempSync, rmSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';

const PATHS = [
    process.env.BROWSER_PATH,
    '/usr/bin/google-chrome', '/usr/bin/chromium', '/usr/bin/chromium-browser',
    '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome',
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
];

export async function launch() {
    const path = PATHS.find((p) => p && existsSync(p));
    if (!path) throw new Error('Chrome ya da Edge bulunamadı; BROWSER_PATH ile yolunu verin.');
    const profile = mkdtempSync(join(tmpdir(), 'fm-tarayici-'));
    const args = ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`, '--no-first-run', '--disable-extensions', 'about:blank'];
    if (process.env.CI) args.unshift('--no-sandbox');
    const child = spawn(path, args);
    const url = await new Promise((resolve, reject) => {
        let text = '';
        const timer = setTimeout(() => {
            reject(new Error(`Tarayıcı açılmadı: ${text}`));
            // Açık kalan süreç ve boruları testi iş süresi dolana dek bekletir.
            child.kill();
            child.stdio.forEach((pipe) => pipe.destroy());
        }, 20000);
        child.stderr.on('data', (d) => {
            text += d;
            const found = text.match(/DevTools listening on (ws:\S+)/);
            if (found) { clearTimeout(timer); resolve(found[1]); }
        });
        child.on('error', reject);
    });
    const socket = new WebSocket(url);
    await new Promise((resolve, reject) => { socket.onopen = resolve; socket.onerror = reject; });
    const waiting = new Map();
    const pages = new Map();
    let last = 0;
    const send = (method, params = {}, sessionId) => new Promise((resolve, reject) => {
        const id = ++last;
        waiting.set(id, { resolve, reject, method });
        socket.send(JSON.stringify({ id, method, params, sessionId }));
    });
    socket.onmessage = ({ data }) => {
        const m = JSON.parse(data);
        if (!m.id) return pages.get(m.sessionId)?.on(m.method, m.params);
        const w = waiting.get(m.id);
        waiting.delete(m.id);
        if (m.error) w.reject(new Error(`${w.method}: ${m.error.message}`)); else w.resolve(m.result);
    };

    return {
        /** Her sayfa kendi çerezleriyle açılır. */
        async page(options) {
            const { browserContextId } = await send('Target.createBrowserContext');
            const { targetId } = await send('Target.createTarget', { url: 'about:blank', browserContextId });
            const { sessionId } = await send('Target.attachToTarget', { targetId, flatten: true });
            const page = new Page((method, params) => send(method, params, sessionId), options);
            pages.set(sessionId, page);
            await page.start();
            return page;
        },
        async close() {
            await send('Browser.close').catch(() => {});
            if (child.exitCode === null) await new Promise((resolve) => { child.on('exit', resolve); setTimeout(resolve, 5000); });
            try { rmSync(profile, { recursive: true, force: true, maxRetries: 5 }); } catch { /* geçici klasörü işletim sistemi temizler */ }
        },
    };
}

class Page {
    errors = [];
    dialogs = [];
    #send;
    #base;
    #scripts;
    #loaded = () => {};
    #times = [];

    constructor(send, { base, scripts = true }) {
        this.#send = send;
        this.#base = base;
        this.#scripts = scripts;
    }

    async start() {
        for (const d of ['Page', 'Runtime', 'Log']) await this.#send(`${d}.enable`);
        if (!this.#scripts) await this.#send('Emulation.setScriptExecutionDisabled', { value: true });
        await this.resize(1280);
    }

    on(method, p) {
        if (method === 'Page.loadEventFired') this.#loaded();
        if (method === 'Runtime.exceptionThrown') this.errors.push(p.exceptionDetails.exception?.description ?? p.exceptionDetails.text);
        if (method === 'Log.entryAdded' && p.entry.level === 'error') this.errors.push(`${p.entry.text} ${p.entry.url ?? ''}`);
        if (method === 'Page.javascriptDialogOpening') {
            this.dialogs.push(p.message);
            this.#send('Page.handleJavaScriptDialog', { accept: true });
        }
    }

    /** `action` bir sayfa yüklemesi başlatır; yükleme bitince döner. `requests`: sunucuya giden istek (form: gönderim ve yönlendirme). */
    async #load(action, requests = 1) {
        // Uygulama kullanıcı başına dakikada 120 istek kabul eder; test hızlı bilgisayarda bunu aşmasın.
        const wait = (this.#times.at(-100) ?? 0) + 60000 - Date.now();
        if (wait > 0) await new Promise((resolve) => { setTimeout(resolve, wait); });
        this.#times.push(...Array(requests).fill(Date.now()));
        let timer;
        const done = new Promise((resolve, reject) => {
            this.#loaded = resolve;
            timer = setTimeout(() => reject(new Error('Sayfa 30 sn içinde yüklenmedi')), 30000);
        });
        try { await Promise.all([done, action()]); } finally { clearTimeout(timer); }
    }

    goto(path) {
        return this.#load(() => this.#send('Page.navigate', { url: this.#base + path }));
    }

    resize(width, height = 900) {
        return this.#send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 768 });
    }

    async run(fn, ...args) {
        const r = await this.#send('Runtime.evaluate', {
            expression: `(${fn})(...${JSON.stringify(args)})`, awaitPromise: true, returnByValue: true,
        });
        if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description ?? r.exceptionDetails.text);
        return r.result.value;
    }

    text() {
        return this.run(() => document.body.innerText);
    }

    /** Formu kullanıcının yaptığı gibi doldurup gönderir: tarayıcı doğrulaması ve Alpine olayları çalışır. */
    submit(form, values = {}) {
        return this.#load(() => this.run((selector, fields) => {
            const el = document.querySelector(selector);
            if (!el) throw new Error(`Form yok: ${selector} (${location.pathname})`);
            for (const [name, value] of Object.entries(fields)) {
                const all = [...el.querySelectorAll(`[name="${name}"]`)].filter((i) => i.type !== 'hidden');
                const input = all.find((i) => i.type === 'radio' && i.value === value) ?? all[0];
                if (!input) throw new Error(`Alan yok: ${name} (${selector})`);
                if (input.type === 'radio' || input.type === 'checkbox') input.checked = value !== false;
                else if (input.tagName === 'SELECT') {
                    const option = [...input.options].find((o) => o.value === value || o.text.trim().startsWith(value));
                    if (!option) throw new Error(`Seçenek yok: ${name}=${value}`);
                    input.value = option.value;
                } else input.value = value;
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
            const bad = [...el.elements].find((i) => i.willValidate && !i.checkValidity());
            if (bad) throw new Error(`Geçersiz alan: ${bad.name} — ${bad.validationMessage}`);
            el.requestSubmit(el.querySelector('button:not([type="button"])'));
        }, form, values), 2);
    }

    async key(key, shift = false) {
        const code = { Tab: 9, Escape: 27, Enter: 13, Home: 36 }[key];
        for (const type of ['keyDown', 'keyUp']) {
            await this.#send('Input.dispatchKeyEvent', { type, key, code: key, windowsVirtualKeyCode: code, modifiers: shift ? 8 : 0, ...(key === 'Enter' && type === 'keyDown' ? { text: '\r' } : {}) });
        }
    }

    async screenshot() {
        return Buffer.from((await this.#send('Page.captureScreenshot', { format: 'png', captureBeyondViewport: false })).data, 'base64');
    }
}
