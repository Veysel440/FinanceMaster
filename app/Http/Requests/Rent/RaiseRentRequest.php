<?php

namespace App\Http\Requests\Rent;

/** Denenen kirayı onaylar (ADR 0088). */
class RaiseRentRequest extends TryRentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Kullanıcının ekranda görüp onayladığı yeni kira. */
            'amount' => $this->positiveAmount(),
            /** Artıştan önceki kira denemede elle yazıldıysa. */
            'rent' => parent::rules()['rent'],
        ];
    }

    public function attributes(): array
    {
        return [...parent::attributes(), 'amount' => __('rent.try.asked')];
    }
}
