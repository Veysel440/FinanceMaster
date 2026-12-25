<?php

namespace App\Http\Resources\NetWorth;

use App\Http\Resources\Planning\Money;
use App\Services\NetWorth\Position;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Net varlığın bugünkü bir kalemi. Borçta tutarlar eksidir.
 *
 * @property array{position: Position, value: int|null, currency: string} $resource
 */
class NetWorthPositionResource extends JsonResource
{
    public function toArray($request)
    {
        $p = $this->resource['position'];
        $value = $this->resource['value'];

        return [
            /** @var 'account'|'installments'|'item'|'portfolio'|'stock'|'loan'|'people' */
            'source' => $p->source,
            /**
             * Hesap, taksit planı, elle izlenen kalem, hisse ya da kredi kimliği; altın ve dövizde ve elden borçlarda null.
             *
             * @var int|null
             */
            'ref_id' => $p->id,
            /** Altın ve dövizde varlığın sembolü, hissede kodu; elden borçlarda boş (kişiler tek kalemde toplanır). */
            'name' => $p->name,
            /** Hesap türü, kalem türü ("home", "loan"…), "portfolio", "stock" ya da elden borcun yönü ("lent", "borrowed"). */
            'type' => $p->type,
            'is_debt' => (bool) $p->isDebt(),
            /** Kalemin kendi birimindeki değeri. */
            'amount' => Money::decimal((int) $p->current(), $p->currency),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $p->currency,
            /** Ana para birimindeki karşılığı; kur bilinmiyorsa null ve toplamlara girmez. */
            'value' => $value === null ? null : Money::decimal($value, $this->resource['currency']),
            /**
             * Elle izlenen kalemin son değer, hissenin son fiyat tarihi; diğerlerinde null.
             *
             * @var string|null
             */
            'valued_on' => $p->valuedOn,
        ];
    }
}
