<?php

namespace App\Http\Requests\Deposit;

use App\Domain\Deposit\DepositRules;
use App\Domain\Market\DecimalText;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\TermDeposit;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Vadeli hesap: ekleme ve düzeltme (ADR 0095). */
class SaveTermDepositRequest extends FormRequest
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
            'bank' => ['bail', 'required', 'string', 'max:60', function (string $attribute, mixed $value, Closure $fail) {
                if ($this->adds() && TermDeposit::where('user_id', $this->user()->id)->count() >= TermDeposit::MAX_PER_USER) {
                    $fail(__('deposit.error.limit', ['max' => TermDeposit::MAX_PER_USER]));
                }
            }],
            'currency' => ['required', Rule::in(Currency::codes())],
            'principal' => $this->positiveAmount(),
            /** Yıllık brüt faiz ya da kâr payı, yüzde: "42.50". */
            'rate' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
            /** Bankanın kestiği vergi, yüzde; boşsa açılış gününün yasal oranı. */
            'tax_rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:50'],
            'opened_on' => ['required', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:'.BusinessDate::todayString()],
            'matures_on' => ['required', 'date_format:Y-m-d', 'after:opened_on'],
            /**
             * Paranın geçtiği hesap; boşsa yalnızca kayıt. Düzeltirken gönderilmelidir: boş değer hesaptaki karşılığını siler.
             * Kimin olduğuna, birimine ve türüne servis bakar.
             */
            'account_id' => [$this->adds() ? 'sometimes' : 'present', 'nullable', 'integer'],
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
            } elseif (! $this->filled('tax_rate') && DepositRules::legalTax($this->currency(), $opened, $matures) === null) {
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
            'currency' => $this->currency(),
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

    protected function currency(): string
    {
        return (string) $this->input('currency');
    }

    /** Yeni kayıt açılıyor mu? */
    protected function adds(): bool
    {
        return $this->route('deposit') === null;
    }
}
