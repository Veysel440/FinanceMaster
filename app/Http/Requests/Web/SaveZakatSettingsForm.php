<?php

namespace App\Http\Requests\Web;

use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;

/** Zekât yılının başlangıcı ve hesaba katılan kalemler (ADR 0102). */
class SaveZakatSettingsForm extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $today = BusinessDate::today();

        return [
            // Üç yıldan eski başlangıçta aradaki yılların tutarı bilinemez.
            'started_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$today->subYearsNoOverflow(3)->toDateString(), 'before_or_equal:'.$today->toDateString()],
            'counted' => ['array', 'max:2000'],
            'counted.*' => ['string', 'max:60'],
        ];
    }

    public function attributes(): array
    {
        return ['started_on' => __('zakat.settings.startedOn')];
    }
}
