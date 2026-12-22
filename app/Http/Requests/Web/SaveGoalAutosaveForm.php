<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Http\Requests\Goal\SaveGoalAutosaveRequest;
use App\Http\Support\AmountInput;
use App\Models\GoalAutosave;
use App\View\MoneyInput;
use App\View\Privacy;

/** Otomatik birikim formu; tutar ve yüzde yerel yazımla ("12,5"). */
class SaveGoalAutosaveForm extends SaveGoalAutosaveRequest
{
    use NormalizesLocalAmounts {
        prepareForValidation as normalizeAmounts;
    }

    /** Gizlilik modunda kayıtlı tutar sayfaya yazılmaz; boş gelen tutar "aynı kalsın" demektir. */
    protected function prepareForValidation(): void
    {
        $this->normalizeAmounts();
        if (! Privacy::enabled() || $this->input('mode') !== GoalAutosave::FIXED || $this->filled('amount')) {
            return;
        }
        $minor = GoalAutosave::where('user_id', $this->user()?->id)->where('goal_id', (int) $this->route('goal'))->value('amount_minor');
        if ($minor !== null) {
            $this->merge(['amount' => AmountInput::normalize(MoneyInput::value((int) $minor))]);
        }
    }

    /** Aynı sayfadaki katkı formuyla hata çakışmasın. */
    protected $errorBag = 'autosave';

    protected function localAmountFields(): array
    {
        return ['amount', 'percent'];
    }
}
