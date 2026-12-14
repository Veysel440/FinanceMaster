// Alpine'in CSP sürümü: eval kullanmaz, nonce'lu güçlü CSP ile çalışır.
// İfadeler yalnızca Alpine.data ile kayıtlı bileşenlerin alan ve yöntemleridir.
import Alpine from '@alpinejs/csp';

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
        this.$nextTick(() => this.$refs.closeButton?.focus());
    },
    close() {
        this.isOpen = false;
    },
}));

// Geri alınamayan işlemler için onay: <form x-data="confirmSubmit" data-confirm="…" x-on:submit="check">.
// JavaScript kapalıysa form onaysız gönderilir; sunucu yine yetki ve kullanım denetler.
Alpine.data('confirmSubmit', () => ({
    check(event) {
        if (!window.confirm(this.$el.dataset.confirm || '')) {
            event.preventDefault();
        }
    },
}));

// Transfer formu: hedef listesinde yalnızca gönderen hesapla aynı para birimindeki
// başka hesaplar seçilebilir. Sunucu aynı kuralı ayrıca denetler.
Alpine.data('transferForm', () => ({
    currency: '',
    noTargets: false,
    init() {
        this.sync();
    },
    sync() {
        const from = this.$refs.from;
        const to = this.$refs.to;
        if (!from || !to) return;
        const chosen = from.selectedOptions[0];
        const currency = chosen ? chosen.dataset.currency || '' : '';
        let open = 0;
        for (const option of to.options) {
            if (!option.value) continue;
            option.disabled = !currency || option.value === from.value || option.dataset.currency !== currency;
            if (!option.disabled) open++;
        }
        this.currency = currency;
        this.noTargets = currency !== '' && open === 0;
        if (to.selectedOptions[0] && to.selectedOptions[0].disabled) {
            to.value = '';
        }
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

window.Alpine = Alpine;
Alpine.start();
