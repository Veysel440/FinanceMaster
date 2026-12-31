<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use App\Services\Insights\GoalForecast;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @property Money $target_amount
 * @property Money $current_amount Katkıların toplamı; yalnızca RecordGoalContribution yazar.
 * @property string $currency ISO 4217 kodu.
 * @property CarbonImmutable|null $archived_at Arşivlenme anı; açık hedefte null (ADR 0032).
 */
class Goal extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'title', 'target_amount', 'end_date',
    ];

    protected $casts = [
        'end_date' => 'date',
        'archived_at' => 'immutable_datetime',
        'target_amount' => AsMoney::class.':target_amount_minor',
        'current_amount' => AsMoney::class.':current_amount_minor',
    ];

    protected static function booted(): void
    {
        static::creating(function (Goal $goal) {
            $goal->currency ??= User::whereKey($goal->user_id)->value('currency');
        });
    }

    /**
     * Arşivlenmiş hedef salt okunurdur: katkı, otomatik birikim ve geri alma
     * kabul etmez; geçmişi korunur (ADR 0032).
     */
    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /** @param  Builder<Goal>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** Hedefe ulaşma yüzdesi, iki basamak ("65.42"). */
    public function progress(): string
    {
        return $this->current_amount->percentOf($this->target_amount);
    }

    /** Kalan tutar (hedefe ulaşıldıysa sıfır). */
    public function remaining(): Money
    {
        $left = $this->target_amount->minus($this->current_amount);

        return $left->isNegative() ? Money::zero($left->currency) : $left;
    }

    /** Bugünden son tarihe kalan tam ay sayısı, en az 1. */
    public function monthsLeft(?CarbonImmutable $today = null): int
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $end = CarbonImmutable::parse($this->end_date)->startOfDay();

        return max(1, (int) floor($today->diffInMonths($end, false)));
    }

    /** Son tarihe yetişmek için her ay ayrılması gereken tutar (kuruş yukarı yuvarlanır). */
    public function monthlyNeeded(?CarbonImmutable $today = null): Money
    {
        $remaining = $this->remaining();
        $months = $this->monthsLeft($today);

        return Money::ofMinor(intdiv($remaining->minor + $months - 1, $months), $remaining->currency);
    }

    /** Birikim hızının ölçüldüğü dönem (ay). */
    public const PACE_MONTHS = 3;

    /**
     * Son PACE_MONTHS aydaki katkıların aylık ortalaması (açılış katkısı hariç).
     * Liste sorgusu `recent_contributions_minor` toplamını önceden yükler.
     */
    public function recentMonthly(): Money
    {
        // Katkısı olmayan hedefte yüklenmiş toplam null'dur; yeniden sorgulanmaz.
        $sum = array_key_exists('recent_contributions_minor', $this->getAttributes())
            ? $this->getAttribute('recent_contributions_minor')
            : $this->contributions()->recent()->sum('amount_minor');

        return Money::ofMinor(intdiv((int) $sum, self::PACE_MONTHS), $this->current_amount->currency);
    }

    /** @return array{state: 'done'|'none'|'too_long'|'ok', months: int|null, finish: CarbonImmutable|null, slack: int|null} */
    public function forecast(CarbonImmutable $today): array
    {
        return GoalForecast::of($this->remaining()->minor, $this->recentMonthly()->minor, $today, $this->end_date->toImmutable());
    }

    /** Bu hızla son tarihe yetişir mi? Tamamlanmış hedefte null. */
    public function onTrack(): ?bool
    {
        if ($this->remaining()->isZero()) {
            return null;
        }

        return $this->recentMonthly()->compare($this->monthlyNeeded()) >= 0;
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasOne<GoalAutosave, $this> */
    public function autosave(): HasOne
    {
        return $this->hasOne(GoalAutosave::class);
    }

    /** @return HasMany<GoalContribution, $this> */
    public function contributions(): HasMany
    {
        return $this->hasMany(GoalContribution::class);
    }

    /** @return HasMany<GoalAutosaveRun, $this> */
    public function autosaveRuns(): HasMany
    {
        return $this->hasMany(GoalAutosaveRun::class);
    }
}
