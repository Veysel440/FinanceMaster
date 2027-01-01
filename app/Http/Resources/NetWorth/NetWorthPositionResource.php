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
            /** @var 'account'|'installments'|'item'|'portfolio'|'loan'|'people'|'circle' */
            'source' => $p->source,
            /**
             * Hesap, taksit planı, elle izlenen kalem, kredi ya da gün kimliği; portföyde ve elden borçlarda null.
             *
             * @var int|null
             */
            'ref_id' => $p->id,
            /** Portföyde varlığın sembolü; elden borçlarda boş (kişiler tek kalemde toplanır). */
            'name' => $p->name,
            /** Hesap türü, kalem türü ("home", "loan"…), "portfolio" ya da elden borcun yönü ("lent", "borrowed"); günde toplanan ("try", "quarter"…). */
            'type' => $p->type,
            'is_debt' => (bool) $p->isDebt(),
            /** Kalemin kendi birimindeki değeri. */
            'amount' => Money::decimal((int) $p->current(), $p->currency),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $p->currency,
            /** Ana para birimindeki karşılığı; kur bilinmiyorsa null ve toplamlara girmez. */
            'value' => $value === null ? null : Money::decimal($value, $this->resource['currency']),
            /**
             * Elle izlenen kalemin son değer tarihi; diğerlerinde null.
             *
             * @var string|null
             */
            'valued_on' => $p->valuedOn,
        ];
    }
}
