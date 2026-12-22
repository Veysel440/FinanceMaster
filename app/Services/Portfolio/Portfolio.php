<?php

namespace App\Services\Portfolio;

use App\Domain\Portfolio\Ledger;
use App\Domain\Portfolio\Trade;
use App\Services\Market\RateHistory;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Altın ve döviz portföyü (ADR 0040): eldeki miktar, maliyet, değer ve kâr.
 * Hiçbiri saklanmaz; kayıtlar üzerinden tek geçişte çıkar. Değer, o gün
 * bozdurulsa ele geçecek olan alış fiyatıyladır.
 */
final class Portfolio
{
    public function __construct(private RateHistory $rates) {}

    /**
     * Kayıtlı bütün varlıklar (satılıp bitenler dâhil).
     *
     * @param  non-empty-list<CarbonImmutable>  $dates  Artan sırada.
     * @return array{assets: list<Asset>, gains: array<int, int>} gains: satış kaydı → kârı.
     */
    public function for(int $userId, array $dates): array
    {
        $days = array_map(fn (CarbonImmutable $d) => $d->toDateString(), $dates);
        $trades = $this->trades($userId, end($days));
        $prices = $trades === [] ? [] : $this->rates->closing(array_keys($trades), $days);

        $assets = [];
        $gains = [];
        foreach ($trades as $symbol => $own) {
            $assets[] = $this->asset($symbol, $own, $prices[$symbol] ?? [], $days, $gains);
        }

        return ['assets' => $assets, 'gains' => $gains];
    }

    /**
     * Defter sırasıyla kayıtlar: gün, aynı gün önce alışlar.
     *
     * @return array<string, non-empty-list<Trade>>
     */
    public function trades(int $userId, ?string $until = null, ?string $symbol = null): array
    {
        $rows = DB::table('portfolio_trades')->where('user_id', $userId)
            ->when($until !== null, fn ($q) => $q->where('traded_on', '<=', $until))
            ->when($symbol !== null, fn ($q) => $q->where('symbol', $symbol))
            ->orderBy('symbol')->orderBy('traded_on')->orderBy('side')->orderBy('id')
            ->get(['id', 'symbol', 'side', 'traded_on', 'quantity', 'price', 'fee_minor']);

        $trades = [];
        foreach ($rows as $r) {
            $trades[(string) $r->symbol][] = new Trade((int) $r->id, $r->side === 'sell', substr((string) $r->traded_on, 0, 10), (int) $r->quantity, (int) $r->price, (int) $r->fee_minor);
        }

        return $trades;
    }

    /**
     * Bir günün fiyatı o güne kadarki son kayıtlı fiyattır. Altın geçmişi
     * yalnızca izlemenin başladığı günden beri vardır; daha eski günde
     * kullanıcının o güne kadarki son alış ya da satış fiyatı geçerlidir.
     *
     * @param  non-empty-list<Trade>  $trades
     * @param  list<array{day: string, price: int}>  $prices  Artan sırada.
     * @param  non-empty-list<string>  $days
     * @param  array<int, int>  $gains
     */
    private function asset(string $symbol, array $trades, array $prices, array $days, array &$gains): Asset
    {
        $ledger = new Ledger;
        $quantities = $values = $costs = $realised = [];
        $price = ['day' => '', 'price' => 0, 'market' => false];
        $exact = true;
        $t = $p = 0;
        foreach ($days as $day) {
            for (; isset($trades[$t]) && $trades[$t]->day <= $day; $t++) {
                $gain = $ledger->apply($trades[$t]);
                if ($trades[$t]->sell) {
                    $gains[$trades[$t]->id] = $gain;
                }
                if ($trades[$t]->day > $price['day']) {
                    $price = ['day' => $trades[$t]->day, 'price' => $trades[$t]->price, 'market' => false];
                }
            }
            for (; isset($prices[$p]) && $prices[$p]['day'] <= $day; $p++) {
                if ($prices[$p]['day'] >= $price['day']) {
                    $price = [...$prices[$p], 'market' => true];
                }
            }
            $quantities[] = $ledger->quantity;
            $values[] = Trade::worth($ledger->quantity, $price['price']);
            $costs[] = $ledger->cost;
            $realised[] = $ledger->realised;
            $exact = $exact && ($ledger->quantity === 0 || RateHistory::isNear($price['day'], $day));
        }

        return new Asset($symbol, $quantities, $values, $costs, $realised, $price, $exact);
    }
}
