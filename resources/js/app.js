// Alpine'in CSP sürümü: eval kullanmaz, nonce'lu güçlü CSP ile çalışır.
// İfadeler yalnızca Alpine.data ile kayıtlı bileşenlerin alan ve yöntemleridir.
import Alpine from '@alpinejs/csp';
import { readInbox } from './share-inbox.js';

const THEMES = ['light', 'dark', 'system'];

function prefersDark() {
    return window.matchMedia('(prefers-color-scheme: dark)').matches;
}

function savedTheme() {
    try {
        const value = localStorage.getItem('theme');
        return THEMES.includes(value) ? value : 'system';
    } catch {
        return 'system';
    }
}

function applyTheme(mode) {
    document.documentElement.classList.toggle('dark', mode === 'dark' || (mode === 'system' && prefersDark()));
    try {
        localStorage.setItem('theme', mode);
    } catch {
        // Gizli pencerede depolama kapalı olabilir; tema yine uygulanır.
    }
    document.dispatchEvent(new CustomEvent('theme-change', { detail: mode }));
}

// "Sistem" seçiliyken işletim sistemi teması değişirse izle.
window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if (savedTheme() === 'system') {
        applyTheme('system');
    }
});

Alpine.data('themeSwitch', () => ({
    mode: savedTheme(),
    init() {
        document.addEventListener('theme-change', (event) => {
            this.mode = event.detail;
        });
    },
    choose() {
        applyTheme(this.$el.dataset.mode);
    },
    isChecked() {
        return this.mode === this.$el.dataset.mode ? 'true' : 'false';
    },
}));

Alpine.data('mobileMenu', () => ({
    isOpen: false,
    open() {
        this.isOpen = true;
        // x-show menüyü bir sonraki karede görünür yapar; gizliyken odak alamaz ve arkadaki sayfada kalırdı.
        this.$nextTick(() => requestAnimationFrame(() => this.$refs.closeButton?.focus()));
    },
    close() {
        if (!this.isOpen) return; // Escape dinleyicisi menü kapalıyken de çalışır; odağı çalmasın.
        this.isOpen = false;
        this.$nextTick(() => this.$refs.openButton?.focus());
    },
    // Menü açıkken Tab arkadaki sayfaya geçmez, başa ya da sona döner.
    trap(event) {
        const items = [...this.$refs.dialog.querySelectorAll('a[href], button, summary')].filter((el) => el.checkVisibility());
        const edge = event.shiftKey ? items[0] : items.at(-1);
        if (document.activeElement === edge) {
            event.preventDefault();
            (event.shiftKey ? items.at(-1) : items[0]).focus();
        }
    },
}));

// Grafiğin değer kutusu: işaretçi ya da ok tuşları en yakın noktayı seçer. Değerler sunucuda
// biçimlenmiş metindir; metinler (kullanıcının yazdığı adlar dahil) textContent ile yazılır.
Alpine.data('chart', () => ({
    series: [],
    points: [],
    at: -1,
    init() {
        Object.assign(this, JSON.parse(this.$root.dataset.chart));
        this.$root.tabIndex = 0; // JavaScript yoksa durak olmaz: gezilecek kutu da yoktur.
    },
    move(event) {
        const box = this.$root.getBoundingClientRect();
        const x = ((event.clientX - box.left) / box.width) * 1000;
        this.show(this.points.reduce((best, p, i) => (Math.abs(p.x - x) < Math.abs(this.points[best].x - x) ? i : best), 0));
    },
    // Parmak kalkınca kutu okunabilsin diye kalır; başka yere dokununca (blur) kapanır.
    leave(event) {
        if (event.pointerType !== 'touch') this.hide();
    },
    focus() {
        if (this.at < 0) this.show(this.points.length - 1);
    },
    key(event) {
        const last = this.points.length - 1;
        const next = { ArrowLeft: Math.max(0, this.at - 1), ArrowRight: Math.min(last, this.at + 1), Home: 0, End: last }[event.key];
        if (event.key === 'Escape') this.hide();
        if (next === undefined) return;
        event.preventDefault();
        this.show(next);
    },
    hide() {
        this.at = -1;
        [this.$refs.rule, this.$refs.tip, ...this.$root.querySelectorAll('[data-dot]')].forEach((el) => { el.hidden = true; });
    },
    show(i) {
        if (i === this.at) return;
        this.at = i;
        const point = this.points[i];
        const { rule, tip } = this.$refs;
        rule.style.left = `${point.x / 10}%`;
        rule.hidden = false;
        this.$root.querySelectorAll('[data-dot]').forEach((dot, k) => {
            const y = point.dots?.[k] ?? null;
            dot.hidden = y === null;
            dot.style.left = `${point.x / 10}%`;
            dot.style.top = `${y / 10}%`;
        });
        const line = (className, ...children) => {
            const el = document.createElement('span');
            el.className = className;
            el.append(...children);
            return el;
        };
        tip.replaceChildren(
            line('block font-medium text-ink', point.title),
            ...point.values.map((value, k) => line('mt-1 flex items-center gap-2',
                line(`shrink-0 ${this.series[k].key}`), line('mr-auto', this.series[k].label), line('pl-3 font-semibold text-ink', value))),
            ...(point.notes ?? []).map(([name, value], k) => line(`mt-1 flex justify-between gap-4${k ? '' : ' border-t border-rule pt-1'}`,
                line('min-w-0 truncate', name), line('shrink-0', value))),
        );
        tip.hidden = false;
        const width = this.$root.clientWidth;
        const x = (point.x / 1000) * width;
        const left = x + 14 + tip.offsetWidth > width ? x - 14 - tip.offsetWidth : x + 14;
        // Nokta yukarıdaysa kutu aşağıda açılır, çizgiyi kapatmaz.
        const dots = (point.dots ?? []).filter((y) => y !== null);
        tip.classList.toggle('chart-tip-low', dots.length > 0 && Math.max(...dots) < 500);
        tip.style.left = `${Math.max(0, Math.min(left, width - tip.offsetWidth))}px`;
    },
}));

// Geri alınamayan işlemler için onay: <form x-data="confirmSubmit" data-confirm="…" x-on:submit="check">.
// JavaScript kapalıysa sunucu yetki ve kullanım denetler; geri alınamayan silmelerde
// `_confirmed` gelmediği için ayrı bir onay sayfası gösterir (confirm-deletion).
Alpine.data('confirmSubmit', () => ({
    check(event) {
        if (!window.confirm(this.$el.dataset.confirm || '')) {
            event.preventDefault();
            return;
        }
        const confirmed = document.createElement('input');
        confirmed.type = 'hidden';
        confirmed.name = '_confirmed';
        confirmed.value = '1';
        this.$el.append(confirmed);
    },
}));

// "Hepsini seç": formdaki işaret kutularını birlikte açar; hepsi açıksa kapatır.
Alpine.data('checkAll', () => ({
    ready: true,
    toggle() {
        const boxes = [...this.$root.querySelectorAll('input[type="checkbox"]')];
        const on = boxes.some((box) => !box.checked);
        boxes.forEach((box) => { box.checked = on; });
    },
}));

// Transfer formu: hedef listesinde yalnızca gönderen hesapla aynı para birimindeki
// başka hesaplar seçilebilir. Sunucu aynı kuralı ayrıca denetler.
Alpine.data('transferForm', () => ({
    exchange: false,
    init() {
        this.sync();
    },
    sync() {
        const from = this.$refs.from;
        const to = this.$refs.to;
        if (!from || !to) return;
        const chosen = from.selectedOptions[0];
        const currency = chosen ? chosen.dataset.currency || '' : '';
        for (const option of to.options) {
            if (!option.value) continue;
            option.disabled = !currency || option.value === from.value;
        }
        if (to.selectedOptions[0] && to.selectedOptions[0].disabled) {
            to.value = '';
        }
        // Giren tutar yalnızca para birimleri farklıyken sorulur (ADR 0076).
        const target = to.selectedOptions[0];
        this.exchange = Boolean(currency && target && target.dataset.currency && target.dataset.currency !== currency);
        const received = this.$refs.received;
        received.disabled = !this.exchange;
        received.required = this.exchange;
    },
}));

// Portföy formu: miktar alanında birim, boş fiyat alanında bugünün fiyatı görünür.
// Fiyat metni sunucuda biçimlenir; burada hesap yapılmaz.
Alpine.data('tradeForm', () => ({
    init() {
        this.sync();
    },
    sync() {
        const { symbol, quantity, price, date } = this.$refs;
        const chosen = symbol && symbol.selectedOptions[0];
        if (!chosen || !quantity || !price || !date) return;
        const side = this.$root.querySelector('input[name="side"]:checked');
        quantity.placeholder = chosen.dataset.unit || '';
        const today = date.value === date.dataset.today;
        price.placeholder = (today && side && chosen.dataset[side.value]) || '';
        if (this.$refs.quote) this.$refs.quote.textContent = today ? chosen.dataset.quote : '';
    },
}));

// Hesap formu: kart alanları yalnızca kredi kartında görünür.
// Kayıt fişi: hesap değişince tutar alanının para birimi ipucu güncellenir.
Alpine.data('transactionForm', () => ({
    sync() {
        const select = this.$refs.account;
        const hint = document.getElementById('alan-amount-ipucu');
        const template = this.$root.dataset.hint;
        if (!select || !hint || !template) return;
        const chosen = select.options[select.selectedIndex];
        hint.textContent = template.replace(':currency', chosen ? chosen.dataset.currency || '' : '');
    },
    // Kategorilere bölme: boş satırlar gizlenir, satır eklenip silinir, kalan yazılır.
    init() {
        const list = this.$refs.splitRows;
        if (!list) return;
        const rows = [...list.children];
        rows.forEach((row, i) => {
            row.querySelector('[data-split-remove]').hidden = false;
            // Boş satırlar JavaScript'siz kullanım içindir; burada "Pay ekle" ile gelir.
            if (i > 0 && this.emptyRow(row)) row.remove();
        });
        this.left();
    },
    emptyRow(row) {
        return !row.querySelector('select').value && !row.querySelector('input').value.trim();
    },
    splitClick(event) {
        const list = this.$refs.splitRows;
        const remove = event.target.closest('[data-split-remove]');
        if (remove) {
            const row = remove.closest('[data-split-row]');
            const next = row.nextElementSibling || row.previousElementSibling;
            if (next) {
                row.remove();
                next.querySelector('select').focus();
            } else {
                row.querySelector('select').value = '';
                row.querySelector('input').value = '';
                row.querySelector('select').focus();
            }
            this.left();
        } else if (event.target.closest('[data-split-add]')) {
            const row = list.lastElementChild.cloneNode(true);
            this.splitNo = (this.splitNo || 100) + 1;
            for (const field of row.querySelectorAll('select, input')) {
                field.name = field.name.replace(/\[\d+\]/, `[${this.splitNo}]`);
                field.value = '';
                field.removeAttribute('aria-invalid');
                field.removeAttribute('aria-describedby');
                field.classList.remove('border-danger');
                field.classList.add('border-rule-strong');
            }
            row.querySelector('p')?.remove();
            list.append(row);
            this.left();
            row.querySelector('select').focus();
        }
    },
    left() {
        const list = this.$refs.splitRows;
        if (!list) return;
        const box = list.closest('[data-splits]');
        const main = this.$root.querySelector('select[name="category_id"]');
        const names = box.dataset;
        const rows = [...list.children];
        rows.forEach((row, i) => {
            for (const field of row.querySelectorAll('select, input')) {
                field.setAttribute('aria-label', field.getAttribute('aria-label').replace(/\d+/, i + 1));
            }
        });
        box.querySelector('[data-split-add]').hidden = rows.length >= Number(names.max);
        // Ana kategori ve başka satırda seçilen kategori ikinci kez seçilemez.
        const used = [main.value, ...rows.map((row) => row.querySelector('select').value)];
        for (const row of rows) {
            const select = row.querySelector('select');
            for (const option of select.options) {
                option.disabled = option.value !== '' && option.value !== select.value && used.includes(option.value);
            }
        }
        const out = this.$refs.splitLeft;
        const total = toMinor(this.$root.querySelector('input[name="amount"]').value);
        const parts = rows.map((row) => row.querySelector('input').value).filter((v) => v.trim() !== '').map(toMinor);
        if (total === null || parts.length === 0 || parts.includes(null) || !main.value) {
            out.textContent = '';
            return;
        }
        const rest = total - parts.reduce((sum, v) => sum + v, 0);
        const amount = new Intl.NumberFormat(names.locale === 'tr' ? 'tr-TR' : 'en-US', { minimumFractionDigits: 2 }).format(Math.abs(rest) / 100);
        out.textContent = (rest > 0 ? names.left : names.over).replace(':category', main.selectedOptions[0].textContent.trim()).replace(':amount', amount);
        out.classList.toggle('text-danger', rest <= 0);
        out.classList.toggle('text-ink-2', rest > 0);
    },
}));

// Yerel tutar → kuruş (sunucudaki AmountInput ile aynı kural: son ayraçtan
// sonra 3 hane binlik, 1–2 hane ondalık). Okunamazsa null.
function toMinor(text) {
    const clean = String(text).replace(/[\s\u00A0\u202F₺$€]|TL|TRY|USD|EUR/gi, '');
    if (!/^[0-9.,]+$/.test(clean)) return null;
    const last = Math.max(clean.lastIndexOf('.'), clean.lastIndexOf(','));
    let lira = clean;
    let kurus = '0';
    if (last >= 0) {
        const tail = clean.slice(last + 1);
        if (tail.length === 3) {
            lira = clean.replace(/[.,]/g, '');
        } else if (tail.length === 1 || tail.length === 2) {
            lira = clean.slice(0, last).replace(/[.,]/g, '') || '0';
            kurus = tail.padEnd(2, '0');
        } else {
            return null;
        }
    }
    if (lira.length > 12) return null;
    return Number(lira) * 100 + Number(kurus);
}

// Taksit önizlemesi: kuruşlar bölünür, artan kuruş 1. taksite (InstallmentSchedule).
Alpine.data('installmentPreview', () => ({
    preview: '',
    noCycle: false,
    init() {
        this.update();
    },
    update() {
        const root = this.$root;
        const card = this.$refs.card;
        const chosen = card ? card.options[card.selectedIndex] : null;
        const currency = chosen ? chosen.dataset.currency : 'TRY';
        this.noCycle = chosen ? chosen.dataset.cycle === '0' : false;
        const total = toMinor(this.$refs.amount ? this.$refs.amount.value : '');
        const count = Number(this.$refs.count ? this.$refs.count.value : 0);
        if (!total || !count || total < count) {
            this.preview = root.dataset.empty;
            return;
        }
        const fmt = new Intl.NumberFormat(root.dataset.locale === 'tr' ? 'tr-TR' : 'en-US', { style: 'currency', currency });
        const money = (minor) => fmt.format(minor / 100);
        const base = Math.floor(total / count);
        const first = base + (total - base * count);
        this.preview = first === base
            ? root.dataset.even.replace(':count', count).replace(':amount', money(base))
            : root.dataset.uneven.replace(':first', money(first)).replace(':rest', count - 1).replace(':amount', money(base));
    },
}));

// Otomatik birikim: seçilen türe göre tutar ya da yüzde alanı görünür.
Alpine.data('autosaveForm', () => ({
    mode: '',
    init() {
        this.sync();
    },
    sync() {
        const checked = this.$root.querySelector('input[name="mode"]:checked');
        this.mode = checked ? checked.value : '';
    },
    isFixed() {
        return this.mode !== 'percent';
    },
    isPercent() {
        return this.mode === 'percent';
    },
}));

// Harcama planı: gelir gününün kaynağına göre tarih, kural ya da süre alanı görünür.
Alpine.data('planForm', () => ({
    source: '',
    init() {
        this.sync();
    },
    sync() {
        this.source = this.$refs.source ? this.$refs.source.value : '';
    },
    isDate() {
        return this.source === 'date';
    },
    isRule() {
        return this.source === 'rule';
    },
    isPeriod() {
        return this.source === 'period';
    },
}));

// SMS sayfası: paylaş menüsünden gelindiyse (?paylasim=1) metni kutuya yazar.
// Metin kendiliğinden gönderilmez; kullanıcı görüp "Oku"ya basar.
Alpine.data('sharedSms', () => ({
    loaded: false,
    async init() {
        const url = new URL(window.location.href);
        if (!url.searchParams.has('paylasim')) return;
        url.searchParams.delete('paylasim');
        window.history.replaceState(window.history.state, '', url);
        const text = await readInbox({ take: true }).catch(() => null);
        if (text) {
            this.$refs.text.value = text;
            this.loaded = true;
            this.$refs.text.focus();
        }
    },
}));

// Yazdırılan sayfa: koyu temanın açık yazısı kâğıtta okunmaz, baskı süresince açık temaya geçilir.
Alpine.data('printPage', () => ({
    init() {
        const root = document.documentElement;
        const dark = root.classList.contains('dark');
        window.addEventListener('beforeprint', () => root.classList.remove('dark'));
        window.addEventListener('afterprint', () => root.classList.toggle('dark', dark));
    },
    print() {
        window.print();
    },
}));

// Seçim değişince formu gönderir (ör. rapor para birimi); JavaScript yoksa
// formun kendi Göster düğmesi var.
Alpine.data('submitOnChange', () => ({
    submit() {
        this.$root.requestSubmit();
    },
}));

// Altın ve döviz fiyatları: sayfa görünürken dakikada bir yenilenir. Sunucu
// yeni fiyatı dakikanın ilk saniyelerinde alır; istek 10.-18. saniyeye yayılır
// ki hem taze fiyat gelsin hem bütün sekmeler aynı anda istemesin. Gecikmiş
// fiyatla açılan sayfa hemen yeniler. Parça sunucuda çizilir ve kaçışlanır;
// istek çerezsizdir, oturumu uzatmaz. Hata olursa eldeki fiyat saatiyle
// birlikte durur, sonraki turda yeniden denenir.
Alpine.data('liveRates', () => ({
    last: Date.now(),
    init() {
        this.offset = 10000 + Math.random() * 8000;
        this.onVisible = () => {
            if (Date.now() - this.last > 60000) this.refresh();
        };
        document.addEventListener('visibilitychange', this.onVisible);
        this.schedule();
        if ('overdue' in this.$root.dataset) this.refresh();
    },
    destroy() {
        clearTimeout(this.timer);
        document.removeEventListener('visibilitychange', this.onVisible);
    },
    schedule() {
        this.timer = setTimeout(() => {
            this.refresh();
            this.schedule();
        }, 60000 - (Date.now() % 60000) + this.offset);
    },
    async refresh() {
        const root = this.$root;
        // Klavyeyle kaynak bağlantısındayken yenileme odağı düşürürdü.
        if (document.hidden || root.contains(document.activeElement)) return;
        this.last = Date.now();
        try {
            const response = await fetch(root.dataset.url, { credentials: 'omit', redirect: 'error' });
            if (response.ok) root.innerHTML = await response.text();
        } catch {
            // Bağlantı yok: eldeki fiyat kalır.
        }
    },
}));

// Senaryo değişikliği: seçilen türün kullanmadığı alanlar gizlenir.
Alpine.data('scenarioForm', () => ({
    fields: '',
    init() {
        this.sync();
    },
    sync() {
        const option = this.$refs.kind ? this.$refs.kind.selectedOptions[0] : null;
        this.fields = option ? option.dataset.fields || '' : '';
    },
    hasRule() {
        return this.fields.includes('rule');
    },
    hasAmount() {
        return this.fields.includes('amount');
    },
    hasPercent() {
        return this.fields.includes('percent');
    },
    hasMonths() {
        return this.fields.includes('months');
    },
}));

// Mutabakat: "bankada yok" işaretlenen hareketler düşülünce kalan fark.
Alpine.data('reconcileForm', () => ({
    gap: 0,
    isReady: true,
    isUntouched: true,
    init() {
        this.update();
    },
    boxes() {
        return [...this.$root.querySelectorAll('input[data-minor]')];
    },
    update() {
        const data = this.$root.dataset;
        this.isUntouched = Number(data.gap) !== 0 && !this.boxes().some((box) => box.checked);
        this.gap = this.boxes().reduce((left, box) => (box.checked ? left - Number(box.dataset.minor) : left), Number(data.gap));
        const fmt = new Intl.NumberFormat(data.locale === 'tr' ? 'tr-TR' : 'en-US', { style: 'currency', currency: data.currency });
        this.$refs.gap.textContent = (this.gap > 0 ? '+' : '') + fmt.format(this.gap / 100);
        const note = this.$refs.excluded;
        if (!note) return;
        const marked = this.boxes().filter((box) => box.checked).reduce((sum, box) => sum + Number(box.dataset.minor), 0);
        note.hidden = !this.boxes().some((box) => box.checked);
        note.textContent = note.hidden
            ? ''
            : note.dataset.text
                  .replace(':marked', (marked > 0 ? '+' : '') + fmt.format(marked / 100))
                  .replace(':book', fmt.format((Number(data.book) - marked) / 100));
    },
    isMatched() {
        return this.gap === 0;
    },
    isOpen() {
        return this.gap !== 0;
    },
    // Öneri tek başına uygulanır: önceki işaretler kalkar, fark tam kapanır.
    apply() {
        const keys = this.$el.dataset.keys.split(' ');
        this.boxes().forEach((box) => {
            box.checked = keys.includes(box.value);
        });
        this.update();
        this.$refs.gap.scrollIntoView({ block: 'center' });
    },
    confirmFix(event) {
        if (!window.confirm(event.currentTarget.dataset.confirm)) {
            event.preventDefault();
        }
    },
}));

Alpine.data('accountForm', () => ({
    type: '',
    init() {
        this.sync();
    },
    sync() {
        this.type = this.$refs.type ? this.$refs.type.value : '';
    },
    isCard() {
        return this.type === 'credit_card';
    },
}));

// Klavye kısayolu: yazı alanında değilken "n" yeni kayıt sayfasını açar.
document.addEventListener('keydown', (event) => {
    if (event.key !== 'n' || event.ctrlKey || event.metaKey || event.altKey) return;
    const target = event.target;
    if (target instanceof HTMLElement && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) return;
    const link = document.querySelector('[data-shortcut="n"]');
    if (link instanceof HTMLAnchorElement) {
        event.preventDefault();
        link.click();
    }
});

// Grafik ve doluluk çubuğu ekrana girince hareket eder (app.css: .waiting). JavaScript yoksa hepsi hemen çizilir.
const seen = new IntersectionObserver((entries) => {
    entries.forEach(({ target, isIntersecting }) => {
        target.classList.toggle('waiting', !isIntersecting);
        if (isIntersecting) seen.unobserve(target);
    });
});
document.querySelectorAll('.reveal').forEach((el) => seen.observe(el));

window.Alpine = Alpine;
Alpine.start();

// PWA: yalnızca paylaş menüsü için service worker (önbellek yok). Adres
// manifest bağlantısından gelir; alt dizinde de doğru kapsamla kaydolur.
const manifest = document.querySelector('link[rel="manifest"]');
if (manifest && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register(new URL('sw.js', manifest.href), { updateViaCache: 'none' }).catch(() => undefined);
}
// Paylaşılıp hiç açılmamış, süresi dolmuş SMS metni tarayıcıda kalmasın.
readInbox({ take: false }).catch(() => undefined);
