<?php

namespace App\Http\Requests\Web;

use App\Domain\Budget\RolloverMode;
use App\Domain\Budget\RolloverRule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Devir kuralı (ADR 0041). "none" kuralı kaldırır; öteki alanlar o zaman okunmaz. */
class UpdateBudgetRolloverForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    /** Başlangıç en çok bu kadar ay geriye ya da ileriye konabilir. */
    public const MAX_MONTHS = 24;

    public const NONE = 'none';

    protected $errorBag = 'rollover';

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
            'mode' => ['required', 'string', Rule::in([self::NONE, ...array_column(RolloverMode::cases(), 'value')])],
            'cap' => ['exclude_if:mode,'.self::NONE, 'nullable', ...$amount],
            'starts' => [
                'exclude_if:mode,'.self::NONE, 'required', 'date_format:Y-m',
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

        return $data['mode'] === self::NONE ? null : new RolloverRule(
            RolloverMode::from($data['mode']),
            $data['starts'],
            isset($data['cap']) ? Money::parseMinor($data['cap']) : null,
        );
    }

    /** Hatalı form yeniden açılınca sayfa devir bölümüne iner; dar ekranda o bölüm aşağıdadır. */
    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#devir';
    }

    protected function localAmountFields(): array
    {
        return ['cap'];
    }
}
