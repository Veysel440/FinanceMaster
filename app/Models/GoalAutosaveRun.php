<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Otomatik birikimin bir ayki çalışması. (hedef, ay) benzersizdir: plan
 * silinip yeniden kurulsa da bir ay iki kez ayrılmaz. Plan silinince kayıt
 * kalır (`goal_autosave_id` boşalır).
 *
 * @property int $id
 * @property int $goal_id
 * @property int|null $goal_autosave_id
 * @property string $period
 * @property string $status
 * @property int $amount_minor
 * @property int|null $goal_contribution_id
 * @property int|null $transfer_id
 * @property CarbonImmutable $ran_on
 * @property CarbonImmutable|null $reversed_at Geri alınma anı (ADR 0032); bağlı transfer ve katkı o anda silinir.
 */
class GoalAutosaveRun extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'goal_id', 'goal_autosave_id', 'period', 'status', 'amount_minor', 'goal_contribution_id', 'transfer_id', 'ran_on',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'ran_on' => 'immutable_date',
        'reversed_at' => 'immutable_datetime',
    ];

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }

    /**
     * Katkıyı tutan çalışma, satır kilidiyle (ADR 0032). Çağıran hedefi önceden
     * kilitler; geri alma da hedeften başladığı için ikisi sıralanır.
     */
    public static function lockedHoldingContribution(int $contributionId): ?self
    {
        return self::where('goal_contribution_id', $contributionId)->lockForUpdate()->first();
    }

    /** Geri alınabilir: para ayrılmış ve henüz geri alınmamış. */
    public function isReversible(): bool
    {
        return $this->status === GoalAutosave::SAVED && $this->reversed_at === null;
    }
}
