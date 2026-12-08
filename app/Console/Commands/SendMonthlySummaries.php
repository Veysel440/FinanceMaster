<?php

namespace App\Console\Commands;

use App\Jobs\SendMonthlySummary;
use App\Models\User;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class SendMonthlySummaries extends Command
{
    protected $signature = 'finance:send-monthly-summaries {--month= : YYYY-MM biçiminde ay (varsayılan: geçen ay)}';

    protected $description = 'Her kullanıcı için aylık finansal özet işini kuyruğa ekler';

    public function handle(): int
    {
        // '!' olmadan bugünün günü kullanılır: ayın 30'unda "2026-02" Mart'a taşardı.
        $month = $this->option('month')
            ? Carbon::createFromFormat('!Y-m', $this->option('month'))->startOfMonth()
            : BusinessDate::today()->subMonthNoOverflow()->startOfMonth();

        $start = $month->toDateString();
        $end = $month->copy()->endOfMonth()->toDateString();

        $count = 0;
        // Demo hesapları geçicidir; onlara özet hazırlanmaz.
        User::query()->where('is_demo', false)->select('id')->chunkById(500, function ($users) use ($start, $end, &$count) {
            foreach ($users as $user) {
                SendMonthlySummary::dispatch($user->id, $start, $end);
                $count++;
            }
        });

        $this->info("{$month->format('Y-m')} için {$count} kullanıcının özeti kuyruğa eklendi.");

        return self::SUCCESS;
    }
}
