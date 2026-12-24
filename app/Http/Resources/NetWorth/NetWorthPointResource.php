<?php

namespace App\Http\Resources\NetWorth;

use App\Http\Resources\Planning\Money;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Net varlığın bir ölçüm günündeki değeri.
 *
 * @property array{date: string, assets: int, debts: int, net: int, change: array<string, int>|null, debt_repaid: int|null, currency: string} $resource
 */
class NetWorthPointResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $m = fn (int $minor): string => Money::decimal($minor, $r['currency']);

        return [
            'date' => (string) $r['date'],
            'assets' => $m($r['assets']),
            'debts' => $m($r['debts']),
            'net' => $m($r['net']),
            /**
             * Önceki ölçümden beri değişimin nedenleri; toplamları net değişimin kendisidir. İlk ölçümde null.
             * savings: gelir − gider. installments: taksitle alınan ve ödenen borç. valuation: elle izlenen kalemin
             * değeri. market: altın ve döviz fiyatı. fx: kur farkı. scope: eklenen ya da kapanan hesap ve kalem.
             *
             * @var array{savings: string, installments: string, valuation: string, market: string, fx: string, scope: string}|null
             */
            'change' => $r['change'] === null ? null : array_map($m, $r['change']),
            /**
             * Önceki ölçümden beri hesaptan ödenen kredi anaparası ve elden borç. `change` toplamına GİRMEZ:
             * hesaptaki para ile borç aynı tutarda azalır. İlk ölçümde null.
             *
             * @var string|null
             */
            'debt_repaid' => $r['debt_repaid'] === null ? null : $m($r['debt_repaid']),
        ];
    }
}
