<?php

namespace App\Console\Commands;

use App\Actions\Installments\PostDueInstallments as Post;
use App\Models\InstallmentPlan;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

class PostDueInstallments extends Command
{
    protected $signature = 'finance:post-installments {--date= : Bu tarih gibi davran (Y-m-d), test ve geri doldurma için}';

    protected $description = 'Vadesi gelen kredi kartı taksitlerini gider olarak yazar';

    public function handle(Post $post): int
    {
        $today = CarbonImmutable::today();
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
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);
        } catch (Throwable) {
            return null;
        }

        // 2026-02-30 gibi taşan günler reddedilir.
        return $date instanceof CarbonImmutable && $date->format('Y-m-d') === $value && ! $date->greaterThan($today) ? $date : null;
    }
}
