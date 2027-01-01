<?php

namespace App\Models;

use App\Domain\Market\MarketSymbol;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Gün (altın günü, para günü; ADR 0093): her dönem aynı miktar toplanır, sırası gelen alır.
 *
 * @property int $user_id
 * @property string $name
 * @property string $asset "try" ya da bir MarketSymbol değeri.
 * @property int $quantity Hisse başına miktar, birimin on binde biri.
 * @property int $shares Kullanıcının hisse sayısı.
 * @property 'weekly'|'biweekly'|'monthly' $frequency
 * @property CarbonImmutable $starts_on
 * @property-read Collection<int, SavingsCircleRound> $rounds
 */
class SavingsCircle extends Model
{
    public const MAX_PER_USER = 20;

    public const MAX_ROUNDS = 60;

    public const MAX_SHARES = 5;

    public const TRY = 'try';

    public const ASSETS = [self::TRY, 'gold', 'quarter', 'half', 'full', 'usd', 'eur'];

    public const FREQUENCIES = ['weekly', 'biweekly', 'monthly'];

    protected $fillable = ['user_id', 'name', 'asset', 'quantity', 'shares', 'frequency', 'starts_on'];

    protected $casts = ['quantity' => 'integer', 'shares' => 'integer', 'starts_on' => 'immutable_date:Y-m-d'];

    /** @return HasMany<SavingsCircleRound, $this> */
    public function rounds(): HasMany
    {
        return $this->hasMany(SavingsCircleRound::class)->orderBy('number');
    }

    /** TL'de null. */
    public function symbol(): ?MarketSymbol
    {
        return MarketSymbol::tryFrom($this->asset);
    }

    /** $number. dönemin günü. */
    public function dueOn(int $number): CarbonImmutable
    {
        return match ($this->frequency) {
            'weekly' => $this->starts_on->addWeeks($number - 1),
            'biweekly' => $this->starts_on->addWeeks(2 * ($number - 1)),
            'monthly' => $this->starts_on->addMonthsNoOverflow($number - 1),
        };
    }

    /**
     * Dönemde el değiştiren miktar. Kendi sırasında kullanıcı kendi koyduğunu geri alır; eline
     * net olarak diğer hisselerin koyduğu geçer. Sıra sahibinin koyup koymaması sonucu değiştirmez.
     */
    public function amountOf(SavingsCircleRound $round): int
    {
        return $round->quantity ?? $this->quantity * ($round->mine ? $this->rounds->count() - $this->shares : $this->shares);
    }

    /** İşaretlenen dönemlere göre verilen eksi alınan: artıysa alacak, eksiyse borç. */
    public function balance(): int
    {
        return $this->rounds->whereNotNull('done_on')->sum(fn (SavingsCircleRound $r) => $r->mine ? -$this->amountOf($r) : $this->amountOf($r));
    }

    public function isFinished(): bool
    {
        return $this->rounds->every(fn (SavingsCircleRound $r) => $r->done_on !== null);
    }

    /** Günü gelmemiş ilk dönem. */
    public function nextRound(CarbonImmutable $today): ?SavingsCircleRound
    {
        return $this->rounds->whereNull('done_on')->filter(fn (SavingsCircleRound $r) => $r->due_on->greaterThanOrEqualTo($today))->sortBy('due_on')->first();
    }

    /** @return Collection<int, SavingsCircleRound> Günü geçmiş ama işaretlenmemiş dönemler. */
    public function missed(CarbonImmutable $today): Collection
    {
        return $this->rounds->whereNull('done_on')->filter(fn (SavingsCircleRound $r) => $r->due_on->lessThan($today))->values();
    }
}
