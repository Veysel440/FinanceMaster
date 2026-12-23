<?php

namespace App\Http\Requests\Card;

use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Services\Cards\InstallmentTrial;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Taksit denemesi (ADR 0042). Veritabanına yazılmaz.
 *
 * @phpstan-type Trial array{account_id: int, total: int, count: int, date: string, cash: int|null}
 */
class TryInstallmentRequest extends FormRequest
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
            /** Kullanıcının etkin kredi kartı. */
            'account_id' => ['required', 'integer', $this->ownActiveAccount()->where('type', Account::CREDIT_CARD)],
            /** Alışverişin taksitli toplam tutarı, kartın para biriminde. */
            'amount' => $this->positiveAmount(),
            'installment_count' => ['required', 'integer', 'min:'.InstallmentSchedule::MIN_COUNT, 'max:'.InstallmentSchedule::MAX_COUNT],
            /** Alışveriş günü; bugün ya da en çok 6 ay sonrası. */
            'purchase_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.BusinessDate::todayString(), 'before_or_equal:'.BusinessDate::today()->addMonthsNoOverflow(InstallmentTrial::MAX_MONTHS_AHEAD)->toDateString()],
            /** Peşin fiyat; verilirse vade farkı hesaplanır. */
            'cash_price' => ['nullable', ...array_diff($this->positiveAmount(), ['required'])],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isEmpty() && Money::parseMinor((string) $this->input('amount')) < $this->integer('installment_count')) {
                $validator->errors()->add('amount', __('cards.trial.form.tooSmall'));
            }
        }];
    }

    public function attributes(): array
    {
        return ['cash_price' => __('cards.trial.form.cash'), 'purchase_date' => __('cards.trial.form.date')];
    }

    /** @return Trial */
    public function trial(): array
    {
        $data = $this->validated();

        return [
            'account_id' => (int) $data['account_id'],
            'total' => Money::parseMinor((string) $data['amount']),
            'count' => (int) $data['installment_count'],
            'date' => (string) $data['purchase_date'],
            'cash' => isset($data['cash_price']) ? Money::parseMinor((string) $data['cash_price']) : null,
        ];
    }
}
