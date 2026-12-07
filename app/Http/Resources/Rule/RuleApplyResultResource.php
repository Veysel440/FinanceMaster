<?php

namespace App\Http\Resources\Rule;

use App\Http\Resources\Transaction\TransactionResource;
use App\Models\Transaction;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Kuralın var olan kayıtlara uygulanma sonucu.
 *
 * @property array{matched: int, changed: int, applied: int, truncated: bool, sample: list<Transaction>} $resource
 */
class RuleApplyResultResource extends JsonResource
{
    public function toArray($request)
    {
        return [
            /** Kurala uyan kayıt sayısı (taksit ve düzenli işlem kayıtları hariç). */
            'matched' => (int) $this->resource['matched'],
            /** Kategorisi ya da açıklaması değişecek kayıt sayısı. */
            'changed' => (int) $this->resource['changed'],
            /** Bu istekte değiştirilen kayıt sayısı (önizlemede 0). */
            'applied' => (int) $this->resource['applied'],
            /** true: sınır aşıldı, kalanlar için yeniden çalıştırılmalı. */
            'truncated' => (bool) $this->resource['truncated'],
            /** Değişecek kayıtlardan ilk birkaçı (en yeniden). */
            'sample' => TransactionResource::collection($this->resource['sample']),
        ];
    }
}
