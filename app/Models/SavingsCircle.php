<?php

namespace App\Models;

use App\Domain\Market\MarketSymbol;
use App\Domain\Portfolio\Trade;
use App\Support\SharedReads;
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

    /** İşaretlerken hesap yerine portföyü seçen değer. */
    public const PORTFOLIO = 'portfolio';

    public const ASSETS = [self::TRY, 'gold', 'quarter', 'half', 'full', 'usd', 'eur'];

    public const FREQUENCIES = ['weekly', 'biweekly', 'monthly'];

    protected $fillable = ['user_id', 'name', 'asset', 'quantity', 'shares', 'frequency', 'starts_on'];

    protected $casts = ['quantity' => 'integer', 'shares' => 'integer', 'starts_on' => 'immutable_date:Y-m-d'];

    /** @return HasMany<SavingsCircleRound, $this> */
    public function rounds(): HasMany
    {
        return $this->hasMany(SavingsCircleRound::class)->orderBy('number');
    }

    /**
     * Sürenler günü en yakın (ya da geçmiş) olandan başlar.
     *
     * @return array{open: Collection<int, self>, finished: Collection<int, self>}
     */
    public static function listOf(int $userId): array
    {
        [$finished, $open] = self::with('rounds.transfer')->where('user_id', $userId)->orderBy('name')->orderBy('id')->get()
            ->partition(fn (self $c) => $c->isFinished());

        return ['open' => $open->sortBy(fn (self $c) => $c->rounds->whereNull('done_on')->min('due_on')?->toDateString())->values(), 'finished' => $finished->values()];
    }

    /** Son işaretlenen dönemin yazıldığı yer: hesap kimliği, "portfolio" ya da boş. Gün boyunca aynı yer kullanılır. */
    public function lastTarget(): string
    {
        $round = $this->rounds->whereNotNull('done_on')->sortBy('updated_at')->last();

        return match (true) {
            $round?->portfolio_trade_id !== null => self::PORTFOLIO,
            $round?->transfer_id !== null => (string) ($round->transfer->from_account_id ?? $round->transfer->to_account_id),
            default => '',
        };
    }

    /** Toplanan para birimi; altın gününde null. */
    public function currency(): ?string
    {
        return $this->asset === self::TRY || $this->symbol()?->isCurrency() ? strtoupper($this->asset) : null;
    }

    /** Para gününde miktarın kuruşu. */
    public static function minor(int $quantity): int
    {
        return intdiv($quantity, intdiv(Trade::UNIT, 100));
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
        return $round->quantity ?? $this->share($round->mine, $this->rounds->count());
    }

    private function share(bool $mine, int $rounds): int
    {
        return $this->quantity * ($mine ? $rounds - $this->shares : $this->shares);
    }

    /**
     * İşaretlenen dönemlere göre verilen eksi alınan: artıysa alacak, eksiyse borç.
     * Bütün sıralar alınıp gün bittiyse geriye alacak kalmaz; miktar yolda değiştiyse fark kazanç ya da kayıptır.
     */
    public function balance(): int
    {
        return $this->isSettled() ? 0 : $this->rounds->whereNotNull('done_on')->sum(fn (SavingsCircleRound $r) => $r->mine ? -$this->amountOf($r) : $this->amountOf($r));
    }

    public function isFinished(): bool
    {
        return $this->rounds->every(fn (SavingsCircleRound $r) => $r->done_on !== null);
    }

    /** Gün bitti ve kullanıcı bütün sıralarını aldı. */
    public function isSettled(): bool
    {
        return $this->isFinished() && $this->rounds->where('mine', true)->count() === $this->shares;
    }

    /**
     * Toplanma günü bu aralıkta olan işaretlenmemiş dönemler (ADR 0094). Günü geçmiş dönem çoğunlukla
     * verilmiş ama işaretlenmemiştir; plana bugünün ödemesi diye girmez.
     *
     * @return list<array{kind: 'circle'|'circle_turn', ref_id: int, date: CarbonImmutable, title: string, amount_minor: int|null, currency: string}> Altın gününde tutar yoktur.
     */
    public static function upcoming(int $userId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        // Dönem başına bir satır, tek sorgu; ortak okumada bir kez okunur.
        $rows = SharedReads::get('circles:'.$userId, fn () => self::query()->where('user_id', $userId)
            ->join('savings_circle_rounds as r', 'r.savings_circle_id', '=', 'savings_circles.id')->whereNull('r.done_on')
            ->select('savings_circles.*', 'r.due_on', 'r.mine')
            ->selectSub(SavingsCircleRound::query()->selectRaw('COUNT(*)')->whereColumn('savings_circle_id', 'savings_circles.id'), 'total')
            ->orderBy('savings_circles.id')->orderBy('r.number')->get());

        $found = [];
        foreach ($rows as $circle) {
            $day = substr((string) $circle->getAttribute('due_on'), 0, 10);
            if ($day >= $from->toDateString() && $day <= $to->toDateString()) {
                $mine = (bool) $circle->getAttribute('mine');
                $currency = $circle->currency();
                $found[] = [
                    'kind' => $mine ? 'circle_turn' : 'circle', 'ref_id' => $circle->id, 'date' => CarbonImmutable::parse($day), 'title' => $circle->name,
                    'amount_minor' => $currency === null ? null : self::minor($circle->share($mine, (int) $circle->getAttribute('total'))), 'currency' => $currency ?? 'TRY',
                ];
            }
        }

        return $found;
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
