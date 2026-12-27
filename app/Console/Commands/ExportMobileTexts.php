<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Next.js istemcisinde karşılığı olmayan bölümlerin metinlerini mobil uygulamaya aktarır.
 * Metnin aslı resources/lang altındadır; üretilen dosyalar elle değiştirilmez (ADR 0082).
 *
 *   php artisan mobile:texts            → mobile/src/messages/server.{tr,en}.json yazar
 *   php artisan mobile:texts --check    → dosyalar güncel değilse hata verir (MobileTextsTest)
 */
class ExportMobileTexts extends Command
{
    public const FILES = ['debts', 'networth', 'portfolio', 'rates'];

    protected $signature = 'mobile:texts {--check : Dosyaları yazmadan güncel olup olmadıklarını denetle}';

    protected $description = 'Mobil uygulamanın sunucudan alınan metinlerini üretir';

    public function handle(): int
    {
        foreach (['tr', 'en'] as $locale) {
            $texts = [];
            foreach (self::FILES as $file) {
                $texts[$file] = $this->icu(require lang_path("$locale/$file.php"));
            }
            $json = json_encode($texts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";
            $path = base_path("mobile/src/messages/server.$locale.json");

            if (! $this->option('check')) {
                file_put_contents($path, $json);
            } elseif (! is_file($path) || str_replace("\r\n", "\n", (string) file_get_contents($path)) !== $json) {
                $this->error("mobile/src/messages/server.$locale.json güncel değil. `php artisan mobile:texts` çalıştırıp commitle.");

                return self::FAILURE;
            }
        }
        $this->info('Mobil metinler güncel.');

        return self::SUCCESS;
    }

    /**
     * ":name" yer tutucusu mobildeki kitaplıkta "{name}" yazılır.
     * shortcut: "{1} … |[2,*] …" çoğulları çevrilmez, projeler ve senaryolar eklenirken gerekir.
     *
     * @param  array<array-key, mixed>  $texts
     * @return array<array-key, mixed>
     */
    private function icu(array $texts): array
    {
        return array_map(fn (mixed $text) => is_array($text) ? $this->icu($text) : preg_replace('/:([a-zA-Z]+)/', '{$1}', (string) $text), $texts);
    }
}
