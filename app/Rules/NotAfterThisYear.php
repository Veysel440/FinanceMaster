<?php

namespace App\Rules;

use App\Support\BusinessDate;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Yıl en çok içinde bulunulan yıldır. `max:2027` yazılsaydı API belgesi her yılbaşı eskir, CI dururdu. */
final class NotAfterThisYear implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $year = BusinessDate::today()->year;
        if ((int) $value > $year) {
            $fail('validation.max.numeric')->translate(['max' => $year]);
        }
    }
}
