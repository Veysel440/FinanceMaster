<?php

namespace App\Http\Requests\Budget;

use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Devir kuralı (ADR 0041). Kural bütçenin kategorisine ve para birimine yazılır. */
class SaveBudgetRolloverRequest extends FormRequest
{
    use MoneyRules;

    /** Başlangıç en çok bu kadar ay geriye ya da ileriye konabilir. */
    public const MAX_MONTHS = 24;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $amount = $this->positiveAmount();
        array_shift($amount);
        $today = BusinessDate::today()->startOfMonth();
        // Eskiden kurulmuş kuralın başlangıcı aralığın gerisinde kalmış olabilir; düzeltirken korunabilir.
        $stored = BudgetRollover::where('user_id', $this->user()->id)
            ->whereIn('category_id', Budget::where('user_id', $this->user()->id)->whereKey($this->route('budget'))->select('category_id'))
            ->first()?->starts_month->format('Y-m');
        $earliest = min($stored ?? '9999-12', $today->subMonths(self::MAX_MONTHS)->format('Y-m'));

        return [
            /** surplus: yalnızca artan geçer. both: artan eklenir, aşım düşülür. */
            'mode' => ['required', 'string', Rule::in(array_column(RolloverMode::cases(), 'value'))],
            /** Bir dönemden ötekine geçebilecek en çok artan, bütçenin biriminde; verilmezse sınırsız. */
            'cap' => ['sometimes', 'nullable', ...$amount],
            /** Kalanı ilk kez devredilecek dönem (Y-m); bugünden en çok 24 ay önce ya da sonra. */
            'starts' => [
                'required', 'date_format:Y-m',
                'after_or_equal:'.$earliest,
                'before_or_equal:'.$today->addMonths(self::MAX_MONTHS)->format('Y-m'),
            ],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'mode' => __('budgets.rollover.mode'),
            'cap' => __('budgets.rollover.capName'),
            'starts' => __('budgets.rollover.starts'),
        ];
    }

    public function rollover(): ?RolloverRule
    {
        $data = $this->validated();

        return new RolloverRule(
            RolloverMode::from($data['mode']),
            $data['starts'],
            isset($data['cap']) ? Money::parseMinor($data['cap']) : null,
        );
    }
}
