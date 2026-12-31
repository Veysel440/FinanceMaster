<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Concerns\MoneyRules;
use Illuminate\Foundation\Http\FormRequest;

/** Ekranda görülen yeni kirayı onaylar (ADR 0088). Tutar formla gelir: başka sekmedeki deneme onaylanmaz. */
class RaiseRentForm extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $this->errorBag = TryRentForm::bag((int) $this->route('rent'));

        return ['amount' => $this->positiveAmount()];
    }
}
