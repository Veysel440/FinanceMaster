<?php

namespace App\Http\Requests\User;

use Illuminate\Foundation\Http\FormRequest;

class ConfirmEmailChangeRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Bağlantı başka bir cihazda açılabilir; yetki belirtecin kendisidir.
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** E-postadaki bağlantıda gelen belirteç. */
            'token' => ['required', 'string', 'size:64', 'alpha_num'],
        ];
    }
}
