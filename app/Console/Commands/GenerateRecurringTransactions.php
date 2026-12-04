<?php

namespace App\Console\Commands;

use App\Actions\Recurring\GenerateRecurringTransactions as Generate;
use App\Models\RecurringRule;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class GenerateRecurringTransactions extends Command
{
    protected $signature = 'finance:generate-recurring {--date= : Bu tarih gibi davran (Y-m-d), test ve geri doldurma için}';

    protected $description = 'Vadesi gelen tekrarlayan gelir/giderleri işlem olarak yazar';

    public function handle(Generate $generate): int
    {
        $today = $this->option('date') ? CarbonImmutable::parse($this->option('date')) : CarbonImmutable::today();
        $total = 0;
        $failed = 0;

        RecurringRule::due($today)->select('id')->chunkById(200, function ($rules) use ($generate, $today, &$total, &$failed) {
            foreach ($rules as $rule) {
                try {
                    $total += $generate->handle($rule, $today);
                } catch (Throwable $e) {
                    // Bir kuraldaki hata diğerlerini durdurmaz; ertesi çalıştırmada yeniden denenir.
                    $failed++;
                    report($e);
                }
            }
        });

        $this->info("{$total} işlem yazıldı".($failed ? ", {$failed} kural hata verdi" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
