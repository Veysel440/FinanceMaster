<?php

namespace App\Http\Requests\Debt;

use App\Models\PersonalDebt;

/** Gönderilmeyen alan değişmez. Tutar, gün ve hesap değişmez; yanlışsa kayıt silinip yeniden yazılır. */
class UpdateDebtRequest extends StoreDebtRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'person' => ['sometimes', 'required', 'string', 'max:80'],
            /** Borcun açıldığı günden önce olamaz. */
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:'.self::LATEST, 'after_or_equal:'.$this->openedOn()],
            'note' => ['sometimes', 'nullable', 'string', 'max:120'],
        ];
    }

    /** @return array{person: string, due_on: string|null, note: string|null} */
    public function details(PersonalDebt $debt): array
    {
        $data = $this->validated();

        return [
            'person' => (string) ($data['person'] ?? $debt->person),
            'due_on' => array_key_exists('due_on', $data) ? $data['due_on'] : $debt->due_on?->toDateString(),
            'note' => array_key_exists('note', $data) ? $data['note'] : $debt->note,
        ];
    }
}
