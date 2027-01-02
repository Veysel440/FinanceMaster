<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Arr;
use LogicException;

/**
 * Next.js istemcisinde karşılığı olmayan bölümlerin metinlerini mobil uygulamaya aktarır.
 * Metnin aslı resources/lang altındadır; üretilen dosyalar elle değiştirilmez (ADR 0082).
 *
 *   php artisan mobile:texts            → mobile/src/messages/server.{tr,en}.json yazar
 *   php artisan mobile:texts --check    → dosyalar güncel değilse hata verir (MobileTextsTest)
 */
class ExportMobileTexts extends Command
{
    /** sms.php, Next.js dosyasının üstüne düzenli kayıt eşleşmelerinin metinlerini de içerir. */
    public const FILES = ['categories', 'circle', 'debts', 'deposit', 'expenses', 'fund', 'health', 'insights', 'networth', 'plan', 'portfolio', 'profile', 'projects', 'rates', 'reconcile', 'rent', 'rentTax', 'rules', 'salary', 'scenarios', 'settings', 'sms', 'stocks', 'subscriptions', 'vehicle', 'warranty', 'year'];

    /** Bu bölümleri aktarılmaz: içgörünün kendi metnini sunucu yazar (App\View\InsightText); hisse sayısı telefonda yazılmaz. */
    private const SKIP = ['insights' => ['type'], 'stocks' => ['list.count']];

    /** web.php'den yalnızca bu bölümler. */
    private const WEB = ['budgets', 'cashflow', 'categories', 'goals', 'import', 'profile', 'recurring', 'refund', 'reports', 'rules', 'settings', 'transactions'];

    protected $signature = 'mobile:texts {--check : Dosyaları yazmadan güncel olup olmadıklarını denetle}';

    protected $description = 'Mobil uygulamanın sunucudan alınan metinlerini üretir';

    public function handle(): int
    {
        foreach (['tr', 'en'] as $locale) {
            $texts = [];
            foreach (self::FILES as $file) {
                $texts[$file] = self::icu(Arr::except(require lang_path("$locale/$file.php"), self::SKIP[$file] ?? []));
            }
            $web = require lang_path("$locale/web.php");
            $texts['web'] = self::icu([
                ...Arr::only($web, self::WEB),
                'dashboard' => [...Arr::only($web['dashboard'], ['balance', 'expected', 'balanceNote', 'noSpend', 'less', 'more']), 'cashflow' => (require lang_path("$locale/common.php"))['nav']['cashflow']],
                'calendar' => Arr::only($web['calendar'], ['busiest', 'busiestNote']),
                'inflation' => Arr::only($web['inflation'], ['threshold', 'thresholdNote', 'thresholdAbove', 'thresholdBelow']),
            ]);
            $texts['today'] = self::icu((require lang_path("$locale/dashboard.php"))['today']);
            // Next.js dosyasında olmayan bölümler; oradaki adlarla karışmasın diye ayrı durur.
            $texts['budgetRules'] = self::icu(Arr::except(Arr::only(require lang_path("$locale/budgets.php"), ['period', 'rollover']), ['rollover.plus', 'rollover.minus']));
            $texts['budgetRules']['upcoming'] = self::icu(['text' => (require lang_path("$locale/budgets.php"))['list']['upcoming']])['text'];
            $texts['cardPaid'] = (require lang_path("$locale/calendar.php"))['day']['cardPaid'];
            $texts['yearReview'] = (require lang_path("$locale/common.php"))['nav']['yearReview'];
            $cards = require lang_path("$locale/cards.php");
            $texts['trial'] = self::icu($cards['trial']);
            $texts['cardPayoff'] = self::icu($cards['payoff']);
            $texts['carriedOver'] = self::icu(['text' => $cards['card']['carriedOver']])['text'];
            $texts['split'] = self::icu((require lang_path("$locale/transactions.php"))['split']);
            $recurring = require lang_path("$locale/recurring.php");
            $texts['cancelBy'] = self::icu(['label' => $recurring['form']['cancelBy'], 'hint' => $recurring['form']['cancelByHint'], 'line' => $recurring['list']['cancelBy']]);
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
     * Laravel yazımını mobildeki kitaplığınkine (ICU) çevirir: ":name" → "{name}",
     * "{0} yok|{1} bir|[2,*] :count tane" → "{count, plural, =0 {yok} =1 {bir} other {{count} tane}}".
     *
     * @param  array<array-key, mixed>  $texts
     * @return array<array-key, mixed>
     */
    public static function icu(array $texts): array
    {
        return array_map(function (mixed $text) {
            if (is_array($text)) {
                return self::icu($text);
            }
            // ICU'da ayraçtan önceki kesme işareti kaçış başlatır; iki tane yazılınca kendisidir.
            $message = fn (string $part) => (string) preg_replace(["/'(?=:[a-zA-Z])/", '/:([a-zA-Z][a-zA-Z0-9_]*)/'], ["''", '{$1}'], $part);
            if (preg_match('/^(?:\{\d+\}|\[\d+,\*\])/', (string) $text) !== 1) {
                return $message((string) $text);
            }

            $forms = array_map(function (string $part) use ($message, $text) {
                if (preg_match('/^(?:\{(\d+)\}|\[\d+,\*\]) ?(.*)$/s', $part, $m, PREG_UNMATCHED_AS_NULL) !== 1) {
                    throw new LogicException("Çoğul metin çevrilemedi: $text");
                }

                return ($m[1] === null ? 'other' : "={$m[1]}").' {'.$message((string) $m[2]).'}';
            }, explode('|', (string) $text));

            return '{count, plural, '.implode(' ', $forms).'}';
        }, $texts);
    }
}
