<?php

namespace App\Http\Resources\Sms;

use App\Models\SmsPattern;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Öğrenilmiş SMS kalıbı. Kalıbın metni saklanmadığı için burada da yoktur:
 * yalnızca sınıfı ve ne kadar kullanıldığı.
 *
 * @mixin SmsPattern
 */
class SmsPatternResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            'id' => (int) $this->id,
            /** @var 'purchase'|'refund'|'incoming'|'outgoing' */
            'class' => (string) $this->class,
            /** Bu kalıpla kaydedilen SMS sayısı. */
            'uses' => (int) $this->uses,
            'last_used_at' => $this->last_used_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
