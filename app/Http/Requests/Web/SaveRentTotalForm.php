<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Evin yıllık kirasını elle yazma; boş gönderilirse kayıtlara dönülür (ADR 0091). */
class SaveRentTotalForm extends FormRequest
{
    use MoneyRules, NormalizesLocalAmounts;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** Aynı sayfada her evin ayrı formu vardır; hata yalnızca kendi formunda görünür. */
    public static function bag(int $homeId): string
    {
        return 'ev-'.$homeId;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $this->errorBag = self::bag((int) $this->route('home'));

        return [
            'year' => ['required', 'integer', Rule::in(RentTaxReport::years(BusinessDate::today()))],
            'total' => ['nullable', ...$this->nonNegativeAmount()],
        ];
    }

    public function minor(): ?int
    {
        $total = $this->validated('total');

        return $total === null ? null : Money::parseMinor((string) $total);
    }

    public function attributes(): array
    {
        return ['total' => __('rentTax.total.field')];
    }

    protected function localAmountFields(): array
    {
        return ['total'];
    }
}
