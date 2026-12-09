<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hedefe ayrılan (artı) ya da hedeften geri alınan (eksi) tutar. Para
 * birimi hedefinkidir. Bir hesaptan para çıkarmaz: gerçek para hareketi
 * gerekiyorsa (birikim hesabına aktarma gibi) transfer ayrıca girilir.
 *
 * @property Money $amount
 */
class GoalContribution extends Model
{
    use HasFactory;

    protected $fillable = ['goal_id', 'user_id', 'amount', 'date', 'note', 'is_opening'];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'date' => 'date',
        'is_opening' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (GoalContribution $contribution) {
            // Hedef ilişkisi aynı kimlikle yüklüyse (kilitli hedef) sorgu atılmaz; yoksa okunur.
            $goal = $contribution->relationLoaded('goal') ? $contribution->getRelation('goal') : null;
            $contribution->currency = $goal instanceof Goal && $goal->id === $contribution->goal_id
                ? $goal->currency
                : (string) Goal::whereKey($contribution->goal_id)->value('currency');
        });
    }

    /**
     * Birikim hızına sayılan katkılar: son Goal::PACE_MONTHS ay, açılış hariç.
     *
     * @param  Builder<GoalContribution>  $query
     */
    public function scopeRecent(Builder $query): void
    {
        $query->where('is_opening', false)
            ->whereDate('date', '>=', now()->subMonths(Goal::PACE_MONTHS)->toDateString());
    }

    /** @return BelongsTo<Goal, $this> */
    public function goal(): BelongsTo
    {
        return $this->belongsTo(Goal::class);
    }
}
