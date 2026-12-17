<?php

namespace App\Http\Requests\User;

use App\Domain\Budget\BudgetPeriods;
use App\Services\Planning\PaymentReminders;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'currency' => 'required|in:TRY,USD,EUR',
            'locale' => 'required|in:tr,en',
            // Son ödemeden kaç gün önce hatırlatılır; 0 kapalı (ADR 0024).
            'payment_reminder_days' => ['sometimes', 'integer', Rule::in(PaymentReminders::DAY_CHOICES)],
            // Bütçe döneminin ilk günü (31: ayın son günü) ve tatile denk gelirse kayması (ADR 0039).
            'budget_start_day' => ['sometimes', 'integer', 'between:1,31'],
            'budget_start_shift' => ['sometimes', 'string', Rule::in(BudgetPeriods::SHIFTS)],
            // Olağandışı harcama uyarısı (ADR 0026).
            'spending_alerts' => ['sometimes', 'boolean'],
            'recurring_suggestions' => ['sometimes', 'boolean'],
            'inflation_notifications' => ['sometimes', 'boolean'],
        ];
    }
}
