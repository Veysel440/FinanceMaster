<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Hedefe otomatik birikim planı (ADR 0025). Her ay `day` gününde sabit
 * tutar ya da önceki ayın gelirinin yüzdesi hedefe ayrılır; iki hesap
 * verilmişse aynı tutar kaynaktan birikim hesabına transfer edilir.
 *
 * @property int $id
 * @property int $user_id
 * @property int $goal_id
 * @property string $mode
 * @property int|null $amount_minor
 * @property int|null $percent_bp
 * @property int $day
 * @property int|null $from_account_id
 * @property int|null $to_account_id
 * @property CarbonImmutable $next_run_on
 * @property string|null $last_period
 * @property string|null $last_status
 * @property CarbonImmutable|null $paused_at
 */
class GoalAutosave extends Model
{
    public const FIXED = 'fixed';

    public const PERCENT = 'percent';

    /** Ayın en geç 28'i: her ayda vardır. */
    public const MAX_DAY = 28;

    public const SAVED = 'saved';

    /** Ayrılacak bir şey yok (gelir yok ya da tutar sıfır). */
    public const NOTHING = 'nothing';

    /** Kaynak hesabın bakiyesi yetmedi; gelecek ay yeniden denenir. */
    public const INSUFFICIENT = 'insufficient';

    /** Hesaplardan biri silinmiş, arşivlenmiş ya da para birimi değişmiş; plan durur. */
    public const ACCOUNT_UNAVAILABLE = 'account_unavailable';

    /** Hedefe ulaşılmış; plan durur. */
    public const COMPLETED = 'completed';

    protected $fillable = [
        'user_id', 'goal_id', 'mode', 'amount_minor', 'percent_bp', 'day',
        'from_account_id', 'to_account_id', 'next_run_on', 'paused_at',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'percent_bp' => 'integer',
        'day' => 'integer',
        'next_run_on' => 'immutable_date',
        'paused_at' => 'immutable_datetime',
    ];

    public function movesMoney(): bool
    {
        return $this->from_account_id !== null || $this->to_account_id !== null;
    }

    /**
     * `$after`'dan sonraki ilk çalışma günü. Son çalışılan ay ($lastPeriod)
     * ya da öncesi atlanır: gün değişse de bir ay iki kez ayrılmaz.
     */
    public static function nextRun(int $day, CarbonImmutable $after, ?string $lastPeriod = null): CarbonImmutable
    {
        $candidate = $after->startOfMonth()->setDay($day);
        while ($candidate->lessThanOrEqualTo($after) || ($lastPeriod !== null && $candidate->format('Y-m') <= $lastPeriod)) {
            $candidate = $candidate->addMonthNoOverflow();
        }

        return $candidate;
    }

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<GoalAutosaveRun, $this> */
    public function runs(): HasMany
    {
        return $this->hasMany(GoalAutosaveRun::class);
    }
}
