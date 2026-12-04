<?php

namespace App\Actions\Recurring;

use App\Models\RecurringRule;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Kural oluşturur ya da günceller. Oluşturulunca başlangıcı bugün ya da
 * geçmişte olan tekrarlar hemen yazılır (bugün başlayan kira bugün görünür).
 */
class SaveRecurringRule
{
    public function __construct(
        private AuditLogger $audit,
        private GenerateRecurringTransactions $generate,
    ) {}

    /** @param  array<string, mixed>  $data */
    public function create(int $userId, array $data): RecurringRule
    {
        $rule = DB::transaction(function () use ($userId, $data) {
            $rule = RecurringRule::create([...$data, 'user_id' => $userId]);
            $this->audit->created('recurring_rule', $rule);

            return $rule;
        });

        $this->generate->handle($rule);

        return $rule->refresh();
    }

    /**
     * Takvim alanları değişmez (bkz. RecurringRule). `paused` ile durdurulup
     * sürdürülebilir; durdurulan süre içindeki tekrarlar sonradan yazılmaz.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(RecurringRule $rule, array $data): RecurringRule
    {
        DB::transaction(function () use ($rule, $data) {
            $rule = RecurringRule::whereKey($rule->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($rule);

            $paused = $data['paused'] ?? null;
            unset($data['paused']);
            $rule->fill($data);

            if ($paused === true && ! $rule->isPaused()) {
                $rule->paused_at = now();
            } elseif ($paused === false && $rule->isPaused()) {
                $rule->paused_at = null;
                $this->skipMissed($rule);
            }

            $rule->save();
            $this->audit->updated('recurring_rule', $rule, $before);
        });

        $this->generate->handle($rule);

        return $rule->refresh();
    }

    public function delete(RecurringRule $rule): void
    {
        DB::transaction(function () use ($rule) {
            $before = $this->audit->snapshot($rule);
            // Üretilmiş işlemler kalır; kural bağı null'a düşer.
            $rule->delete();
            $this->audit->deleted('recurring_rule', $rule, $before);
        });
    }

    /** Durdurulmuşken geçen tekrarları atlar: sıradaki tekrar bugün ya da sonrası olur. */
    private function skipMissed(RecurringRule $rule): void
    {
        $today = CarbonImmutable::today();
        $n = $rule->occurrence_count;

        while (($date = $rule->occurrence($n)) !== null && $date->lessThan($today)) {
            $n++;
        }

        $rule->occurrence_count = $n;
    }
}
