<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\Sms\PreviewSmsRequest;
use App\Services\Sms\SmsText;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Web SMS önizleme: tek metin kutusu. SMS'ler boş satırla ayrılır (Next.js ve
 * paylaşım hedefiyle aynı kural); fazlası okunmaz, kaç tane atlandığı söylenir.
 */
class PreviewSmsForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Sınır: en çok SMS × en uzun SMS, ayraçlarıyla birlikte; fazlası işlenmeden reddedilir.
        return ['text' => ['required', 'string', 'max:'.(PreviewSmsRequest::MAX_MESSAGES * (SmsText::MAX_LENGTH + 4))]];
    }

    /** @return list<string> */
    public static function split(string $text): array
    {
        $parts = preg_split('/\r?\n[ \t]*\r?\n/', $text) ?: [];

        return array_values(array_filter(array_map('trim', $parts), fn (string $p) => $p !== ''));
    }
}
