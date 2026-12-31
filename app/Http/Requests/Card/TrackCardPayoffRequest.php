<?php

namespace App\Http\Requests\Card;

use App\Services\Cards\CardPayoff;
use Illuminate\Validation\Rule;

/** İzlenecek borçtan çıkış planı (ADR 0084): denemenin alanları ve ödeme sırası. */
class TrackCardPayoffRequest extends CardPayoffRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            /** Artan para önce en yüksek faize (rate) ya da önce en küçük borca (small). */
            'order' => ['required', 'string', Rule::in([CardPayoff::HIGHEST_RATE, CardPayoff::SMALLEST])],
        ];
    }
}
