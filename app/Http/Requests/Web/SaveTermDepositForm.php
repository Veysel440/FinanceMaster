<?php

namespace App\Http\Requests\Web;

use App\Domain\Deposit\DepositRules;
use App\Domain\Market\DecimalText;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Support\AmountInput;
use App\Http\Support\DecimalInput;
use App\Models\TermDeposit;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Vadeli hesap: ekleme ve düzeltme (ADR 0095). Oranlar yüzde olarak yazılır: "42,5". */
class SaveTermDepositForm extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['principal' => AmountInput::normalize($this->input('principal'))]);
        foreach (['rate', 'tax_rate'] as $field) {
            $value = $this->input($field);
            $this->merge([$field => DecimalInput::normalize(is_string($value) ? trim($value, "% \t") : $value, app()->getLocale())]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'bank' => ['bail', 'required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->adds() && TermDeposit::where('user_id', $this->user()->id)->count() >= TermDeposit::MAX_PER_USER) {
                    $fail(__('deposit.error.limit', ['max' => TermDeposit::MAX_PER_USER]));
                }
            }],
            'currency' => ['required', Rule::in(Currency::codes())],
            'principal' => $this->positiveAmount(),
            'rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
            'tax_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:50'],
            'opened_on' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:'.BusinessDate::todayString()],
            'matures_on' => ['required', 'date_format:Y-m-d', 'after:opened_on'],
            // Kimin olduğuna, birimine ve türüne servis bakar.
            'account_id' => ['nullable', 'integer'],
        ];
    }

    /** @return list<Closure> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            [$opened, $matures] = [CarbonImmutable::parse((string) $this->input('opened_on')), CarbonImmutable::parse((string) $this->input('matures_on'))];
            if ($matures->gt($opened->addYearsNoOverflow(TermDeposit::MAX_YEARS))) {
                $validator->errors()->add('matures_on', __('deposit.error.tooLong', ['max' => TermDeposit::MAX_YEARS]));
            } elseif (! $this->filled('tax_rate') && DepositRules::legalTax((string) $this->input('currency'), $opened, $matures) === null) {
                $validator->errors()->add('tax_rate', __('deposit.error.taxUnknown'));
            }
        }];
    }

    /** @return array{bank: string, currency: string, principal_minor: int, rate: int, tax_rate: int|null, opened_on: string, matures_on: string} */
    public function deposit(): array
    {
        $data = $this->validated();

        return [
            'bank' => (string) $data['bank'],
            'currency' => (string) $data['currency'],
            'principal_minor' => Money::parseMinor((string) $data['principal']),
            'rate' => (int) DecimalText::toScaled($data['rate'], 2),
            'tax_rate' => DecimalText::toScaled($data['tax_rate'] ?? null, 2),
            'opened_on' => (string) $data['opened_on'],
            'matures_on' => (string) $data['matures_on'],
        ];
    }

    /** Paranın çıktığı hesap; boşsa yalnızca kayıt. */
    public function accountId(): ?int
    {
        return $this->filled('account_id') ? $this->integer('account_id') : null;
    }

    public function attributes(): array
    {
        return collect(['bank', 'currency', 'principal', 'rate', 'tax_rate', 'opened_on', 'matures_on', 'received', 'closed_on', 'account_id'])
            ->mapWithKeys(fn (string $field) => [$field => __('deposit.form.fields.'.$field)])->all();
    }

    /** Yeni kayıt açılıyor mu? */
    protected function adds(): bool
    {
        return $this->route('deposit') === null;
    }
}
