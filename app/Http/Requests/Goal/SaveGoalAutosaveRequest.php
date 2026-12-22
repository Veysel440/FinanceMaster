<?php

namespace App\Http\Requests\Goal;

use App\Http\Requests\Concerns\MoneyRules;
use App\Models\GoalAutosave;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Otomatik birikim planı (ADR 0025). Hesaplar ikisi birlikte verilir ya da
 * hiç verilmez; hesabı silinmiş transfer planını yalnız katkıya çevirmek
 * açıkça `moves_money: false` ister (ADR 0045). Hesapların kart olmaması ve hedefle aynı para biriminde
 * olması denetleyicide, hedef bilindikten sonra denetlenir.
 */
class SaveGoalAutosaveRequest extends FormRequest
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
            /** @var 'fixed'|'percent' */
            'mode' => ['required', Rule::in([GoalAutosave::FIXED, GoalAutosave::PERCENT])],
            /** Her ay ayrılacak tutar (mode=fixed). */
            'amount' => ['exclude_unless:mode,'.GoalAutosave::FIXED, ...$this->positiveAmount()],
            /** Önceki ayın gelirinin yüzdesi, 0.01–100 (mode=percent). */
            'percent' => ['exclude_unless:mode,'.GoalAutosave::PERCENT, 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:100'],
            /** Ayın günü, 1–28. */
            'day' => ['required', 'integer', 'min:1', 'max:'.GoalAutosave::MAX_DAY],
            /** Para da taşınsın mı; verilmezse hesapların verilip verilmediğine bakılır. */
            'moves_money' => ['sometimes', 'boolean'],
            /** Verilirse aynı tutar bu hesaptan birikim hesabına transfer edilir. */
            'from_account_id' => ['nullable', 'integer', 'required_with:to_account_id', $this->ownActiveAccount()],
            'to_account_id' => ['nullable', 'integer', 'required_with:from_account_id', 'different:from_account_id', $this->ownActiveAccount()],
            'paused' => ['sometimes', 'boolean'],
        ];
    }
}
