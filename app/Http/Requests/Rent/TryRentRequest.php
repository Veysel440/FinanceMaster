<?php

namespace App\Http\Requests\Rent;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

/**
 * İstenen kirayı dener (ADR 0085). Veritabanına yazılmaz.
 *
 * @phpstan-type Trial array{rent: int|null, asked: int|null, rate: int|null}
 */
class TryRentRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $amount = ['nullable', ...array_slice($this->positiveAmount(), 1)];

        return [
            /** Artıştan önceki kira; verilmezse düzenli ödemeden okunur. */
            'rent' => $amount,
            /** İstenen yeni kira. */
            'asked' => $amount,
            /** Resmî oran yüklü değilse elle yazılır, yüzde: "31.13". */
            'rate' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:200'],
        ];
    }

    public function attributes(): array
    {
        return ['rent' => __('rent.try.rent'), 'asked' => __('rent.try.asked'), 'rate' => __('rent.try.rate')];
    }

    /** @return Trial Kuruş; oran on binde bir: "31.13" → 3113. */
    public function trial(): array
    {
        $minor = function (string $key): ?int {
            $value = $this->validated($key);

            return $value === null ? null : Money::parseMinor((string) $value);
        };

        return ['rent' => $minor('rent'), 'asked' => $minor('asked'), 'rate' => $minor('rate')];
    }
}
