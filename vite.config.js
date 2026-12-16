import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

// Sunucuda Node çalışmaz: varlıklar burada derlenir, public/build'e yazılır.
export default defineConfig({
    // Göreli adres: uygulama alt klasörde (site.com/finans) çalışınca CSS'teki
    // yazı tipleri alan adının kökünde aranmasın.
    base: './',
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
