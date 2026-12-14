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
