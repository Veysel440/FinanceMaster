<?php

namespace App\Jobs;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\User;
use App\Notifications\GoalAutosaveNotification;
use App\Services\Goals\GoalAutosaver;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Bir planın bu ayki birikimi (ADR 0025). Tekrar güvenlidir: plan kilitli, ay benzersiz. */
class RunGoalAutosave implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public int $planId,
        public int $userId,
        public string $today,
    ) {}

    public function handle(GoalAutosaver $autosaver): void
    {
        // Komut seçtikten sonra hesap silinmeye alınmış olabilir.
        $user = User::find($this->userId);
        if ($user === null || $user->is_demo || $user->deletion_scheduled_at !== null) {
            return;
        }

        $autosaver->run($this->planId, $user->id, CarbonImmutable::parse($this->today, BusinessDate::timezone()), function (GoalAutosave $plan, Goal $goal, GoalAutosaveRun $run) use ($user) {
            if ($run->status === GoalAutosave::NOTHING) {
                return;
            }
            $user->notify(new GoalAutosaveNotification(
                $run->status,
                $goal->id,
                $goal->title,
                Money::ofMinor($run->amount_minor, Currency::from($goal->currency))->toDecimal(),
                $goal->currency,
                $run->transfer_id !== null,
            ));
        });
    }
}
