<?php

namespace App\Http\Resources\Reconciliation;

use App\Http\Resources\Planning\Money;
use App\Services\Reconciliation\Movement;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hesaptaki tek hareket: işlem ya da transferin bu hesaba düşen ucu.
 *
 * @property array{movement: Movement, currency: string} $resource
 */
class MovementResource extends JsonResource
{
    public function toArray($request)
    {
        $m = $this->resource['movement'];

        return [
            /** Tamamlarken `pending` içinde gönderilir: "t12" (işlem) ya da "r5" (transfer). */
            'key' => $m->key,
            /** @var 'transaction'|'transfer' */
            'type' => $m->isTransfer() ? 'transfer' : 'transaction',
            'ref_id' => $m->id(),
            'date' => $m->date,
            /** Açıklama ya da kategori; transferde ok ve karşı hesap. */
            'name' => $m->name,
            /** Hesabın biriminde; hesaptan çıkan eksidir. */
            'amount' => Money::decimal($m->minor, $this->resource['currency']),
        ];
    }
}
