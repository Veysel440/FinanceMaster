<?php

namespace App\Http\Requests\Sms;

use App\Services\Sms\SmsText;
use Illuminate\Foundation\Http\FormRequest;

class PreviewSmsRequest extends FormRequest
{
    /** Bir istekte en fazla SMS. */
    public const MAX_MESSAGES = 50;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Banka SMS'leri (her biri ayrı). Önizleme hiçbir şey yazmaz; SMS metni saklanmaz. */
            'messages' => ['required', 'array', 'min:1', 'max:'.self::MAX_MESSAGES],
            'messages.*' => ['required', 'string', 'max:'.SmsText::MAX_LENGTH],
        ];
    }
}
