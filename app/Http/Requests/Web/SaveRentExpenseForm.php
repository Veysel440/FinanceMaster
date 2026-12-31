<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\RentalHomeExpense;
use App\Models\Transaction;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Kiraya verilen evin gerçek gideri (ADR 0092). */
class SaveRentExpenseForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    /** Sayfada başka formlar da vardır; hata yalnızca burada görünür. */
    public const BAG = 'gider';

    protected $errorBag = self::BAG;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;

        return [
            'year' => ['bail', 'required', 'integer', Rule::in(RentTaxReport::years(BusinessDate::today()))],
            'home' => ['bail', 'required', 'integer', Rule::exists('rental_homes', 'id')->where('user_id', $userId), function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                if (RentalHomeExpense::where('user_id', $userId)->count() >= RentalHomeExpense::MAX_PER_USER) {
                    $fail(__('rentTax.expenses.limit', ['max' => RentalHomeExpense::MAX_PER_USER]));
                }
            }],
            'kind' => ['bail', 'required', 'string', Rule::in(RentalHomeExpense::KINDS), function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                $year = $this->integer('year');
                if ($value === RentalHomeExpense::PRICE_SHARE && RentalHomeExpense::where('user_id', $userId)->where('kind', $value)->whereBetween('spent_on', [$year.'-01-01', $year.'-12-31'])->exists()) {
                    $fail(__('rentTax.expenses.oneShare'));
                }
            }],
            'spent_on' => ['bail', 'required', 'date_format:Y-m-d', 'after_or_equal:'.$this->integer('year').'-01-01', 'before_or_equal:'.min($this->integer('year').'-12-31', BusinessDate::todayString())],
            'amount' => ['bail', ...$this->positiveAmount()],
            'note' => ['nullable', 'string', 'max:120'],
            'transaction_id' => ['bail', 'nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($userId) {
                $transaction = self::payments($userId)->find($value);
                if ($transaction === null) {
                    $fail(__('rentTax.expenses.notExpense'));

                    return;
                }
                $amount = $this->input('amount');
                // Aynı ödeme iki kez gider yazılmasın; bölünmüş fatura iki eve paylaştırılabilir.
                $written = (int) RentalHomeExpense::where('user_id', $userId)->where('transaction_id', $transaction->id)->sum('amount_minor');
                if (is_string($amount) && preg_match('/^\d{1,9}(\.\d{1,2})?$/', $amount) && $written + Money::parseMinor($amount) > self::remaining($transaction)) {
                    $fail(__('rentTax.expenses.overTransaction'));
                }
            }],
        ];
    }

    /** @return Builder<Transaction> Gider yazılabilecek işlemler: TL giderler, iade kayıtları hariç. */
    public static function payments(int $userId): Builder
    {
        return Transaction::query()->where('user_id', $userId)->where('type', 'expense')->where('currency', 'TRY')->whereNull('reverses_transaction_id');
    }

    /** İşlemden iadeler düşülünce kalan tutar. */
    public static function remaining(Transaction $transaction): int
    {
        return max(0, $transaction->amount->minor - $transaction->reversedMinor());
    }

    /** @return array<string, mixed> */
    public function expense(): array
    {
        $data = $this->validated();

        return [
            'rental_home_id' => (int) $data['home'], 'transaction_id' => $data['transaction_id'] ?? null, 'kind' => $data['kind'],
            'spent_on' => $data['spent_on'], 'amount_minor' => Money::parseMinor((string) $data['amount']), 'note' => $data['note'] ?? null,
        ];
    }

    public function attributes(): array
    {
        return collect(['home', 'kind', 'spent_on', 'amount', 'note'])->mapWithKeys(fn (string $f) => [$f => __('rentTax.expenses.fields.'.$f)])->all();
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }
}
