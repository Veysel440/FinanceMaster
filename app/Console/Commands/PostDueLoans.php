<?php

namespace App\Console\Commands;

use App\Models\Loan;
use App\Services\Debts\Loans;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class PostDueLoans extends Command
{
    protected $signature = 'finance:post-loans {--date= : Bu tarih gibi davran (Y-m-d), test ve geri doldurma için}';

    protected $description = 'Vadesi gelen kredi taksitlerini yazar: anapara transfer, faiz gider';

    public function handle(Loans $loans): int
    {
        $today = BusinessDate::today();
        if ($this->option('date') !== null) {
            $given = $this->pastDate((string) $this->option('date'), $today);
            if ($given === null) {
                $this->error('--date geçmiş ya da bugünkü bir gün olmalı (Y-m-d).');

                return self::INVALID;
            }
            $today = $given;
        }
        $total = 0;
        $failed = 0;

        Loan::due($today)->chunkById(200, function ($due) use ($loans, $today, &$total, &$failed) {
            foreach ($due as $loan) {
                try {
                    $total += $loans->postDue($loan, $today);
                } catch (Throwable $e) {
                    // Bir kredideki hata diğerlerini durdurmaz; ertesi çalıştırmada yeniden denenir.
                    $failed++;
                    report($e);
                }
            }
        });

        $this->info("{$total} kredi taksiti yazıldı".($failed ? ", {$failed} kredi hata verdi" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Geleceğin taksiti erken yazılmaz; geri doldurma yalnızca geçmiş ya da bugünkü günler için. */
    private function pastDate(string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        $date = BusinessDate::parseStrict($value);

        return $date !== null && ! $date->greaterThan($today) ? $date : null;
    }
}
