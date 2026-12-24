<?php

namespace App\Services\Insights;

use App\Domain\Insight\InsightType;
use App\Models\FinancialInsight;
use App\Models\User;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** İçgörülerin kaydı ve kullanıcının seçimleri (ADR 0062). */
final class FinancialInsights
{
    /** Erteleme seçenekleri (gün). */
    public const SNOOZE_DAYS = [7, 30];

    public function __construct(private InsightFinder $finder) {}

    /** Bugün hesaplanmadıysa hesaplar; aynı gün ikinci kez hesap yapılmaz. */
    public function ensureFresh(User $user, ?CarbonImmutable $today = null): void
    {
        $today ??= BusinessDate::today();
        if (substr((string) $user->getAttribute('insights_refreshed_on'), 0, 10) !== $today->toDateString()) {
            $this->refresh($user, $today);
        }
    }

    /**
     * Bulunanları yazar. Aynı (tür, konu, dönem) yeniden bulunursa sayıları
     * güncellenir, okundu/gizlendi/ertelendi seçimi korunur. Koşulu kalkan kapanır.
     */
    public function refresh(User $user, ?CarbonImmutable $today = null): int
    {
        $today ??= BusinessDate::today();
        $currency = (string) ($user->currency ?: 'TRY');
        $rows = [];
        foreach (SharedReads::block(fn () => $this->finder->find($user->id, $currency, $today)) as $f) {
            $rows[$f['type']->value.'|'.$f['subject'].'|'.$f['period']] = [
                'user_id' => $user->id, 'type' => $f['type']->value, 'subject' => $f['subject'], 'period' => $f['period'],
                'severity' => $f['severity'], 'priority' => $f['type']->priority($f['severity']), 'currency' => $currency, 'amount_minor' => $f['amount_minor'],
                'data' => json_encode($f['data']), 'resolved_at' => null, 'created_at' => now(), 'updated_at' => now(),
            ];
        }

        DB::transaction(function () use ($user, $rows, $today) {
            User::whereKey($user->id)->lockForUpdate()->first(['id']);
            if ($rows !== []) {
                DB::table('financial_insights')->upsert(array_values($rows), ['user_id', 'type', 'subject', 'period'], ['severity', 'priority', 'currency', 'amount_minor', 'data', 'resolved_at', 'updated_at']);
            }
            $gone = [];
            foreach (DB::table('financial_insights')->where('user_id', $user->id)->whereNull('resolved_at')->get(['id', 'type', 'subject', 'period']) as $row) {
                if (! isset($rows[$row->type.'|'.$row->subject.'|'.$row->period])) {
                    $gone[] = $row->id;
                }
            }
            DB::table('financial_insights')->whereIn('id', $gone)->update(['resolved_at' => now()]);
            DB::table('users')->where('id', $user->id)->update(['insights_refreshed_on' => $today->toDateString()]);
        }, attempts: 3);
        $user->setAttribute('insights_refreshed_on', $today->toDateString());
        $user->syncOriginalAttribute('insights_refreshed_on');

        return count($rows);
    }

    /**
     * @param  'open'|'snoozed'|'dismissed'  $status
     * @return Builder<FinancialInsight>
     */
    public function query(User $user, string $status = 'open'): Builder
    {
        $muted = InsightType::inGroups($user->muted_insights ?? []);

        return FinancialInsight::query()->where('user_id', $user->id)->withStatus($status)->when($muted !== [], fn ($q) => $q->whereNotIn('type', $muted));
    }

    public function find(int $userId, int $id): ?FinancialInsight
    {
        return FinancialInsight::where('user_id', $userId)->find($id);
    }

    public function read(FinancialInsight $insight): void
    {
        $insight->forceFill(['read_at' => $insight->read_at ?? now()])->save();
    }

    public function dismiss(FinancialInsight $insight): void
    {
        $insight->forceFill(['dismissed_at' => $insight->dismissed_at ?? now(), 'snoozed_until' => null])->save();
    }

    public function snooze(FinancialInsight $insight, int $days): void
    {
        $insight->forceFill(['snoozed_until' => BusinessDate::today()->addDays($days)->toDateString(), 'dismissed_at' => null])->save();
    }

    public function restore(FinancialInsight $insight): void
    {
        $insight->forceFill(['dismissed_at' => null, 'snoozed_until' => null])->save();
    }

    /** @param  list<string>  $groups */
    public function mute(User $user, array $groups): void
    {
        $user->forceFill(['muted_insights' => $groups === [] ? null : $groups])->save();
    }
}
