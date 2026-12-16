<?php

namespace App\Services\Planning\Scenarios;

use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Senaryoların kaydı. Sayı sınırları kullanıcı/senaryo satırı kilitlenerek
 * denetlenir: eşzamanlı iki istek sınırı birlikte aşamaz.
 */
class Scenarios
{
    public const TEMPLATES = ['blank', 'purchase', 'loan', 'job_loss', 'raise'];

    /** İşten ayrılma şablonunun süresi: acil durum fonu önerilerinin üst ucu. */
    private const JOB_LOSS_MONTHS = 6;

    private const RAISE_PERCENT = 25;

    /** Yeni senaryo; şablon, en büyük düzenli geliri kullanarak ilk değişikliği ekleyebilir. */
    public function create(int $userId, string $name, string $currency, string $template): Scenario
    {
        return $this->insideLimit($userId, function () use ($userId, $name, $currency, $template) {
            $scenario = Scenario::create(['user_id' => $userId, 'name' => $name, 'currency' => $currency]);
            $first = match ($template) {
                'job_loss' => ['kind' => ChangeKind::RuleStop, 'months' => self::JOB_LOSS_MONTHS],
                'raise' => ['kind' => ChangeKind::RulePercent, 'percent' => self::RAISE_PERCENT],
                default => null,
            };
            $salary = $first === null ? null : $this->usableRules($userId, $currency)->where('type', 'income')->orderByDesc('amount_minor')->orderBy('id')->first();
            if ($salary !== null) {
                $scenario->adjustments()->create([...$first, 'recurring_rule_id' => $salary->id, 'starts_on' => $salary->next_run_on]);
            }

            return $scenario;
        });
    }

    public function copy(Scenario $scenario): Scenario
    {
        return $this->insideLimit($scenario->user_id, function () use ($scenario) {
            $name = __('scenarios.copyName', ['name' => $scenario->name]);
            $copy = Scenario::create(['user_id' => $scenario->user_id, 'name' => Str::limit($name, 80, ''), 'currency' => $scenario->currency]);
            $copy->adjustments()->createMany($scenario->adjustments->map(fn (ScenarioChange $c) => $c->only($c->getFillable()))->all());

            return $copy;
        });
    }

    /** @param  array<string, mixed>  $data */
    public function addChange(Scenario $scenario, array $data): ScenarioChange
    {
        return DB::transaction(function () use ($scenario, $data) {
            $locked = Scenario::whereKey($scenario->id)->lockForUpdate()->firstOrFail();
            if ($locked->adjustments()->count() >= Scenario::MAX_CHANGES) {
                throw ValidationException::withMessages(['kind' => __('scenarios.limit.changes', ['max' => Scenario::MAX_CHANGES])]);
            }

            return $locked->adjustments()->create($data);
        });
    }

    /**
     * Senaryoda değiştirilebilecek düzenli işlemler: sürmekte olanlar.
     *
     * @return Builder<RecurringRule>
     */
    public function usableRules(int $userId, string $currency): Builder
    {
        return RecurringRule::where('user_id', $userId)->where('currency', $currency)
            ->whereNull('paused_at')->whereNotNull('next_run_on')
            ->whereHas('account', fn ($q) => $q->whereNull('archived_at'));
    }

    /** @param  Closure(): Scenario  $make */
    private function insideLimit(int $userId, Closure $make): Scenario
    {
        return DB::transaction(function () use ($userId, $make) {
            User::whereKey($userId)->lockForUpdate()->first();
            if (Scenario::where('user_id', $userId)->count() >= Scenario::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('scenarios.limit.scenarios', ['max' => Scenario::MAX_PER_USER])]);
            }

            return $make();
        });
    }
}
