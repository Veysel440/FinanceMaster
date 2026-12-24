<?php

namespace App\Services\Health;

use App\Models\FinancialHealthSnapshot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;

/** Aylık puan kayıtları: ayda bir yazılır, geçmiş ay sonradan üretilmez (ADR 0061). */
final class HealthHistory
{
    /** Gösterilen en eski ay. */
    public const MONTHS = 24;

    public function __construct(private FinancialHealth $health) {}

    /** Bu ayın kaydı yoksa yazar. */
    public function record(User $user, CarbonImmutable $today): bool
    {
        $currency = (string) ($user->currency ?: 'TRY');
        $h = $this->health->for($user->id, $currency, $today);

        return FinancialHealthSnapshot::insertOrIgnore([
            'user_id' => $user->id, 'currency' => $currency, 'month' => $today->startOfMonth()->toDateString(), 'version' => $h['version'],
            'score' => $h['score'], 'coverage' => $h['coverage'], 'components' => json_encode(array_map(fn (array $c) => $c['score'], $h['components'])), 'created_at' => now(),
        ]) > 0;
    }

    /** @return Collection<int, FinancialHealthSnapshot> Eskiden yeniye. */
    public function for(int $userId, string $currency, CarbonImmutable $today): Collection
    {
        return FinancialHealthSnapshot::where('user_id', $userId)->where('currency', $currency)
            ->where('month', '>=', $today->startOfMonth()->subMonths(self::MONTHS)->toDateString())->orderBy('month')->get();
    }

    /**
     * Altı ve on iki ay önceki puana göre fark; kayıt yoksa ya da puanlama
     * kuralı değiştiyse null.
     *
     * @param  Collection<int, FinancialHealthSnapshot>  $history
     * @return array{6: int|null, 12: int|null}
     */
    public static function changes(Collection $history, ?int $score, CarbonImmutable $today): array
    {
        $version = (int) config('financial_health.version');
        $change = function (int $months) use ($history, $score, $today, $version): ?int {
            $month = $today->startOfMonth()->subMonths($months)->toDateString();
            $before = $history->first(fn (FinancialHealthSnapshot $s) => $s->month->toDateString() === $month && $s->version === $version)?->score;

            return $score === null || $before === null ? null : $score - $before;
        };

        return [6 => $change(6), 12 => $change(12)];
    }
}
