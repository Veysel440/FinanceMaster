<?php

namespace App\Http\Resources\Reconciliation;

use App\Http\Resources\Planning\Money;
use App\Services\Reconciliation\Movement;
use App\Services\Reconciliation\Suggestion;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Farkı kuruşu kuruşuna açıklayan bir olasılık.
 *
 * @property array{suggestion: Suggestion, currency: string} $resource
 */
class SuggestionResource extends JsonResource
{
    public function toArray($request)
    {
        $s = $this->resource['suggestion'];

        return [
            /**
             * later: `bank_until` gününden sonrakiler bankaya yansımamış. still_pending: geçen sefer bekleyenler hâlâ bekliyor.
             * duplicate: ilk hareket fazladan yazılmış, ikincisi aslı. pending: hareketler bankaya yansımamış.
             * sign: gelir ile gider karışmış. digits: tutar yanlış yazılmış, doğrusu `correct_amount` olabilir.
             *
             * @var 'later'|'still_pending'|'duplicate'|'pending'|'sign'|'digits'
             */
            'kind' => $s->kind,
            /** Hareketler `pending` olarak gönderilince fark kapanır mı? Değilse kaydın kendisi düzeltilmelidir. */
            'solved_by_pending' => (bool) $s->isPending(),
            'movements' => MovementResource::collection(array_map(
                fn (Movement $m) => ['movement' => $m, 'currency' => $this->resource['currency']], $s->movements,
            )),
            /** Yalnızca digits; artı tutar. */
            'correct_amount' => is_int($s->detail) ? Money::decimal($s->detail, $this->resource['currency']) : null,
            /** Yalnızca later. */
            'bank_until' => is_string($s->detail) ? $s->detail : null,
        ];
    }
}
