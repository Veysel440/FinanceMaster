<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Debt\StoreDebtRequest;

/** Kişiyle borç formu (ADR 0043): API kuralları, yerel tutar yazımıyla. Düzenlemede yalnızca ad, gün ve not değişir. */
class SaveDebtForm extends StoreDebtRequest
{
    use NormalizesLocalAmounts;

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = parent::rules();
        if ($this->route('debt') === null) {
            return $rules;
        }

        return [
            'person' => $rules['person'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.self::LATEST, 'after_or_equal:'.$this->openedOn()],
            'note' => $rules['note'],
        ];
    }

    /** @return array{person: string, due_on: string|null, note: string|null} */
    public function details(): array
    {
        $data = $this->validated();

        return ['person' => (string) $data['person'], 'due_on' => $data['due_on'] ?? null, 'note' => $data['note'] ?? null];
    }
}
