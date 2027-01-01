<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Dönemi verildi/alındı işaretleme (ADR 0094). Hesabın sahibi ve birimi hesap kilitliyken serviste denetlenir. */
class MarkCircleRoundForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    public const PORTFOLIO = 'portfolio';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['paid'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'done' => ['required', 'boolean'],
            'done_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.BusinessDate::todayString()],
            'target' => ['nullable', 'string', 'regex:/^(portfolio|[1-9]\d{0,17})$/D'],
            'paid' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
        ];
    }

    public function toPortfolio(): bool
    {
        return $this->validated('target') === self::PORTFOLIO;
    }

    public function accountId(): ?int
    {
        $target = $this->validated('target');

        return $target === null || $this->toPortfolio() ? null : (int) $target;
    }

    public function paidMinor(): ?int
    {
        $paid = $this->validated('paid');

        return $paid === null ? null : Money::parseMinor((string) $paid);
    }

    public function attributes(): array
    {
        return ['done_on' => __('circle.mark.day'), 'target' => __('circle.mark.target'), 'paid' => __('circle.mark.paid')];
    }
}
