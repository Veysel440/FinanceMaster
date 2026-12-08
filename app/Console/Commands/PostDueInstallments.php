<?php

namespace App\Console\Commands;

use App\Actions\Installments\PostDueInstallments as Post;
use App\Models\InstallmentPlan;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class PostDueInstallments extends Command
{
    protected $signature = 'finance:post-installments {--date= : Bu tarih gibi davran (Y-m-d), test ve geri doldurma için}';

    protected $description = 'Vadesi gelen kredi kartı taksitlerini gider olarak yazar';

    public function handle(Post $post): int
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

        InstallmentPlan::due($today)->select('id')->chunkById(200, function ($plans) use ($post, $today, &$total, &$failed) {
            foreach ($plans as $plan) {
                try {
                    $total += $post->handle($plan, $today);
                } catch (Throwable $e) {
                    // Bir plandaki hata diğerlerini durdurmaz; ertesi çalıştırmada yeniden denenir.
                    $failed++;
                    report($e);
                }
            }
        });

        $this->info("{$total} taksit yazıldı".($failed ? ", {$failed} plan hata verdi" : '').'.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /** Geleceğin taksiti erken yazılmaz; geri doldurma yalnızca geçmiş ya da bugünkü günler için. */
    private function pastDate(string $value, CarbonImmutable $today): ?CarbonImmutable
    {
        $date = BusinessDate::parseStrict($value);

        return $date !== null && ! $date->greaterThan($today) ? $date : null;
    }
}
