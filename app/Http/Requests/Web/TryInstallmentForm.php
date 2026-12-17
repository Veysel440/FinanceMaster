<?php

namespace App\Http\Requests\Web;

use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\Account;
use App\Services\Cards\InstallmentTrial;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Request;
use Illuminate\Validation\Validator;

/**
 * Taksit denemesi (ADR 0042). Veritabanına yazılmaz: tutarlar adreste
 * görünmesin ve sayfa yenilenebilsin diye son deneme oturumda durur.
 *
 * @phpstan-type Stored array{account_id: int, total: int, count: int, date: string, cash: int|null}
 */
class TryInstallmentForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    private const SESSION_KEY = 'installment_trial';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['amount', 'cash_price'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = BusinessDate::today();

        return [
            'account_id' => ['required', 'integer', $this->ownActiveAccount()->where('type', Account::CREDIT_CARD)],
            'amount' => $this->positiveAmount(),
            'installment_count' => ['required', 'integer', 'min:'.InstallmentSchedule::MIN_COUNT, 'max:'.InstallmentSchedule::MAX_COUNT],
            'purchase_date' => [
                'required', 'date_format:Y-m-d', 'after_or_equal:'.$today->toDateString(),
                'before_or_equal:'.$today->addMonthsNoOverflow(InstallmentTrial::MAX_MONTHS_AHEAD)->toDateString(),
            ],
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

    /** Doğrulanmış denemeyi oturuma yazar. */
    public function remember(): void
    {
        $data = $this->validated();
        $this->session()->put(self::SESSION_KEY, [
            'account_id' => (int) $data['account_id'],
            'total' => Money::parseMinor((string) $data['amount']),
            'count' => (int) $data['installment_count'],
            'date' => (string) $data['purchase_date'],
            'cash' => isset($data['cash_price']) ? Money::parseMinor((string) $data['cash_price']) : null,
        ]);
    }

    /**
     * Son deneme. Dünden kalan bir alışveriş günü bugüne çekilir.
     *
     * @return Stored|null
     */
    public static function stored(Request $request): ?array
    {
        $trial = $request->session()->get(self::SESSION_KEY);

        return $trial === null ? null : [...$trial, 'date' => max($trial['date'], BusinessDate::todayString())];
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(self::SESSION_KEY);
    }
}
