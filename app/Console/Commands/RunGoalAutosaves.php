<?php

namespace App\Console\Commands;

use App\Jobs\RunGoalAutosave;
use App\Models\GoalAutosave;
use App\Support\BusinessDate;
use Illuminate\Console\Command;

/**
 * Vadesi gelen otomatik birikim planlarını kuyruğa atar (ADR 0025).
 * Kaçırılan günler de yakalanır: vadesi bugün ya da öncesi olan her plan
 * bir kez çalışır, sonraki günü bugünden sonraya kayar.
 */
class RunGoalAutosaves extends Command
{
    protected $signature = 'finance:run-goal-autosaves';

    protected $description = 'Vadesi gelen otomatik hedef birikimlerini çalıştırır.';

    public function handle(): int
    {
        $today = BusinessDate::todayString();
        $queued = 0;

        GoalAutosave::query()
            ->whereNull('paused_at')
            ->where('next_run_on', '<=', $today)
            ->whereHas('user', fn ($q) => $q->where('is_demo', false)->whereNull('deletion_scheduled_at'))
            ->select(['id', 'user_id'])
            ->toBase()
            // Sıralama yok: (paused_at, next_run_on, user_id) dizininden aralık okunur,
            // birincil anahtar taranmaz. Vadeli planlar günde planların ~1/28'idir.
            ->cursor()
            ->each(function ($row) use ($today, &$queued) {
                RunGoalAutosave::dispatch((int) $row->id, (int) $row->user_id, $today);
                $queued++;
            });

        $this->info("{$queued} otomatik birikim kuyruğa alındı.");

        return self::SUCCESS;
    }
}
