<?php

namespace App\Http\Requests\Circle;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\SavingsCircle;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Dönemi verildi/alındı işaretleme (ADR 0094). Hesabın sahibi ve birimi hesap kilitliyken serviste denetlenir. */
class MarkCircleRoundRequest extends FormRequest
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
            /** false: işaret ve onunla yazılan hesap ya da portföy kaydı geri alınır. */
            'done' => ['required', 'boolean'],
            /** Paranın verildiği ya da alındığı gün; boşsa toplanma günü, henüz gelmediyse bugün. */
            'done_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.BusinessDate::todayString()],
            /** Paranın çıktığı ya da girdiği hesabın kimliği ("12") ya da "portfolio"; boşsa yalnızca işaretlenir. */
            'target' => ['nullable', 'string', 'regex:/^(portfolio|[1-9]\d{0,17})$/D'],
            /** Altın gününde hesaptan kuyumcuya ödenen TL; yalnızca altın verilirken ve hesap seçildiyse. */
            'paid' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
        ];
    }

    public function toPortfolio(): bool
    {
        return $this->validated('target') === SavingsCircle::PORTFOLIO;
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
