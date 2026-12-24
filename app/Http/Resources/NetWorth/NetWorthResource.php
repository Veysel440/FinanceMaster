<?php

namespace App\Http\Resources\NetWorth;

use App\Http\Resources\Planning\Money;
use App\Services\NetWorth\Position;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Net varlık ve geçmişi (ADR 0036). Toplamlar kullanıcının ana para birimine
 * çevrilidir; kalemler ayrıca kendi birimindeki tutarı taşır.
 *
 * @property array<string, mixed> $resource
 */
class NetWorthResource extends JsonResource
{
    /** @param  array<string, mixed>  $resource  NetWorth::for() sonucu ve `stale`. */
    public function __construct(array $resource, private string $currency)
    {
        parent::__construct($resource);
    }

    public function toArray($request)
    {
        $r = $this->resource;
        $c = $this->currency;
        $now = $r['points'][array_key_last($r['points'])];
        $points = [];
        foreach ($r['points'] as $i => $point) {
            // Değişim iki ölçüm arasındadır: ilk ölçümün değişimi yoktur.
            $points[] = [...$point, 'date' => $r['dates'][$i], 'change' => $i === 0 ? null : $r['changes'][$i - 1], 'debt_repaid' => $i === 0 ? null : $r['repaid'][$i - 1], 'currency' => $c];
        }

        return [
            /**
             * Toplamların birimi: kullanıcının ana para birimi.
             *
             * @var 'TRY'|'USD'|'EUR'
             */
            'currency' => $c,
            'assets' => Money::decimal($now['assets'], $c),
            /** Artı yazılır. */
            'debts' => Money::decimal($now['debts'], $c),
            /** Varlıklar − borçlar. */
            'net' => Money::decimal($now['net'], $c),
            /** Geçmişin bütün tutarları kendi gününün kuru ve fiyatıyla mı? Değilse yakın bir günün kuru kullanıldı. */
            'exact' => (bool) $r['exact'],
            /** Bugünkü değer, şu an yenilenemeyen (ya da hiç alınamamış) bir kur ya da fiyata mı dayanıyor? */
            'stale' => (bool) $r['stale'],
            /**
             * Kuru bilinmediği için toplamlara GİRMEYEN para birimleri; bunların kalemlerinde `value` null'dır.
             *
             * @var list<string>
             */
            'missing_currencies' => $r['missing'],
            /** Ay sonları ve bugün, eskiden yeniye; kayıtların başladığı ilk ölçümden itibaren. */
            'points' => NetWorthPointResource::collection($points),
            /** Bugünkü kalemler: hesaplar, kalan taksitler, elle izlenenler, portföy, krediler, elden borçlar. */
            'positions' => NetWorthPositionResource::collection(array_map(fn (Position $p) => [
                'position' => $p,
                'value' => $r['converter']->convert((int) $p->current(), $p->currency, $c),
                'currency' => $c,
            ], $r['positions'])),
        ];
    }
}
