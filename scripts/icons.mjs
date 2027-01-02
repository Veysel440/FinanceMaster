// Kullanılan Lucide simgelerini resources/icons altına kopyalar (depoya girer).
// Sunucuda node_modules yoktur; <x-icon> bu dosyaları okur.
// Yeni simge: adı listeye ekle, `npm run icons` çalıştır.
import { copyFileSync, mkdirSync, readdirSync, rmSync } from 'node:fs';
import { join } from 'node:path';

const ICONS = [
    'alert-triangle', 'archive', 'archive-restore', 'arrow-right', 'banknote', 'bell', 'book-open', 'calculator', 'calendar-days', 'calendar-range', 'calendar-sync', 'car', 'copy', 'pause', 'play',
    'chart-candlestick', 'chart-column', 'chart-spline', 'check', 'check-check', 'chevron-left', 'chevron-right', 'coins', 'credit-card',
    'download', 'eye', 'eye-off', 'file-spreadsheet', 'file-text', 'chevron-down', 'file-clock', 'file-up', 'flask-conical', 'folder-open', 'gem', 'hand-coins', 'hand-heart', 'heart-pulse', 'history', 'house',
    'landmark', 'life-buoy', 'lightbulb', 'lock', 'log-out', 'menu', 'message-square-text', 'monitor', 'moon', 'pause', 'pencil',
    'piggy-bank', 'play', 'plus', 'receipt-text', 'repeat', 'rotate-cw', 'scale', 'search', 'settings', 'shield-check', 'sparkles',
    'sun', 'tags', 'trash-2', 'trending-up', 'triangle-alert', 'undo-2', 'user-round', 'users-round', 'vault', 'wallet', 'wand-sparkles', 'x',
];

const source = 'node_modules/lucide-static/icons';
const target = 'resources/icons';
const available = new Set(readdirSync(source));
rmSync(target, { recursive: true, force: true });
mkdirSync(target, { recursive: true });
for (const name of ICONS) {
    if (!available.has(`${name}.svg`)) {
        throw new Error(`Simge bulunamadı: ${name}`);
    }
    copyFileSync(join(source, `${name}.svg`), join(target, `${name}.svg`));
}
console.log(`${ICONS.length} simge kopyalandı.`);
