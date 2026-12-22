<?php

namespace App\Http\Requests\Reconciliation;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Services\Reconciliation\Reconciliations;
use Illuminate\Foundation\Http\FormRequest;

/** Mutabakatı tamamlama: bankada görünmeyen hareketler ve kalan farkın çaresi. */
class CompleteReconciliationRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Bankada henüz görünmeyen hareketlerin anahtarları (durumdaki `movements[].key`). */
            'pending' => ['nullable', 'array', 'max:'.Reconciliations::MAX_PENDING],
            'pending.*' => ['required', 'string', 'regex:/^[tr][1-9]\d{0,17}$/D'],
            /** match: fark kapandıysa tamamlar. record: kalan fark için gelir/gider yazar. opening: açılış bakiyesini düzeltir (yalnızca ilk mutabakatta). */
            'action' => ['required', 'in:match,record,opening'],
            /** Durumda görülen `open.difference`: düzeltme yalnızca hâlâ aynıysa yazılır. record ve opening için zorunlu. */
            'difference' => ['required_unless:action,match', 'nullable', ...$this->signedAmount()],
        ];
    }

    /** @return list<string> */
    public function pending(): array
    {
        return array_values(array_unique($this->validated('pending') ?? []));
    }

    public function fix(): ?string
    {
        $action = (string) $this->validated('action');

        return $action === 'match' ? null : $action;
    }

    /** Kullanıcının gördüğü fark, kuruş. */
    public function seenGap(): ?int
    {
        $difference = $this->validated('difference');

        return $difference === null ? null : Money::parseMinor((string) $difference);
    }
}
