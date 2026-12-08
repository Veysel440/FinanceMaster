<?php

namespace App\Http\Requests\Planning;

use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

class CalendarRequest extends FormRequest
{
    /** Takvim kuralları ileriye doğru açar; sınırsız ay, sınırsız döngü demek. */
    private const YEARS = 5;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Ay (YYYY-AA); verilmezse bu ay. Bugünden en çok 5 yıl önce ya da sonra. */
            'month' => [
                'sometimes', 'date_format:Y-m',
                'after_or_equal:'.BusinessDate::today()->startOfMonth()->subYears(self::YEARS)->format('Y-m'),
                'before_or_equal:'.BusinessDate::today()->startOfMonth()->addYears(self::YEARS)->format('Y-m'),
            ],
        ];
    }
}
