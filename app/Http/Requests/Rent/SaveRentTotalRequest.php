<?php

namespace App\Http\Requests\Rent;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Services\Rents\RentTaxReport;
use Illuminate\Foundation\Http\FormRequest;

/** Evin yıllık kirasını elle yazma; boş gönderilirse kayıtlara dönülür (ADR 0091). */
class SaveRentTotalRequest extends FormRequest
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
            'year' => ['required', ...RentTaxReport::yearRules()],
            /** Evin toplam kirası, paydan önce, TL. null: kayıtlardan okunur. */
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
}
