<?php

namespace App\Http\Resources\Circle;

use App\Domain\Portfolio\Trade;
use App\Http\Resources\Planning\Money;
use App\Models\SavingsCircle;
use App\Models\SavingsCircleRound;
use App\Services\Market\MarketRates;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use App\View\AssetText;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Altın ya da para günü (ADR 0093, 0094). Miktarlar `asset` birimindedir: para gününde tutar ("5000.00"),
 * altın gününde gram ya da adet ("2.5").
 *
 * @mixin SavingsCircle
 */
class SavingsCircleResource extends JsonResource
{
    public function toArray($request)
    {
        $today = BusinessDate::today()->startOfDay();
        $next = $this->nextRound($today);
        $balance = $this->balance();
        $rate = $this->symbol() === null ? null : (SharedReads::get('market-rates', fn () => array_column(app(MarketRates::class)->latest(), null, 'symbol'))[$this->asset] ?? null);

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            /** @var 'try'|'gold'|'quarter'|'half'|'full'|'usd'|'eur' */
            'asset' => $this->asset,
            /**
             * Para gününde birimi; altın gününde null.
             *
             * @var 'TRY'|'USD'|'EUR'|null
             */
            'currency' => $this->currency(),
            /** Hisse başına miktar. */
            'quantity' => $this->text($this->quantity),
            /** Kullanıcının hisse sayısı. */
            'shares' => (int) $this->shares,
            /** @var 'weekly'|'biweekly'|'monthly' */
            'frequency' => $this->frequency,
            'starts_on' => $this->starts_on->toDateString(),
            /** Bütün dönemler işaretlendi. */
            'finished' => $this->isFinished(),
            /** İşaretlenen dönemlerden: artı alacak, eksi borç. */
            'balance' => $this->text($balance),
            /**
             * Alacağın alış, borcun satış fiyatıyla TL karşılığı, işaretsiz; para TL ise ya da fiyat bilinmiyorsa null.
             *
             * @var string|null
             */
            'worth' => $rate === null || $balance === 0 ? null : Money::decimal(Trade::worth(abs($balance), $balance > 0 ? $rate->buy : $rate->sell), 'TRY'),
            /**
             * Fiyat güncel değilse günü; güncelse null.
             *
             * @var string|null
             */
            'worth_date' => $rate?->isStale() ? $rate->quotedAt->toDateString() : null,
            /**
             * Günü gelmemiş ilk dönem; `left` kalan gün, 0 bugün.
             *
             * @var array{number: int, left: int}|null
             */
            'next' => $next === null ? null : ['number' => $next->number, 'left' => (int) $today->diffInDays($next->due_on)],
            /** Günü geçmiş ama işaretlenmemiş dönem sayısı; `balance` bunları saymaz. */
            'missed' => $this->missed($today)->count(),
            /**
             * Son işaretlenen dönemin yazıldığı yer: hesap kimliği ya da "portfolio"; yalnızca işaretlendiyse null.
             *
             * @var string|null
             */
            'last_target' => $this->lastTarget() ?: null,
            /**
             * Sırayla bütün dönemler. `mine`: sıra kullanıcıda; `amount` o zaman eline geçen, değilse vereceği.
             * `recorded_in`: karşılığı hesaba ya da portföye de yazıldıysa.
             *
             * @var list<array{number: int, due_on: string, done_on: string|null, mine: bool, person: string|null, amount: string, recorded_in: 'account'|'portfolio'|null}>
             */
            'rounds' => $this->rounds->map(fn (SavingsCircleRound $r) => [
                'number' => $r->number,
                'due_on' => $r->due_on->toDateString(),
                'done_on' => $r->done_on?->toDateString(),
                'mine' => $r->mine,
                'person' => $r->person,
                'amount' => $this->text($this->amountOf($r)),
                'recorded_in' => $r->transfer_id !== null ? 'account' : ($r->portfolio_trade_id !== null ? 'portfolio' : null),
            ])->all(),
        ];
    }

    private function text(int $quantity): string
    {
        $currency = $this->currency();

        return $currency !== null ? Money::decimal(SavingsCircle::minor($quantity), $currency) : ($quantity < 0 ? '-' : '').AssetText::decimal(abs($quantity), 'en', grouped: false);
    }
}
