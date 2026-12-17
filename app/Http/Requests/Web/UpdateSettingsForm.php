<?php

namespace App\Http\Requests\Web;

use App\Http\Requests\User\UpdateSettingsRequest;

/**
 * Web ayar formu: API kurallarının aynısı. HTML'de işaretsiz kutu hiç
 * gönderilmez; formda her kutudan önce "0" değerli gizli alan durur, bu yüzden
 * açma/kapama alanları burada zorunludur (eksik alan sessizce "değişmedi"
 * sayılmasın).
 */
class UpdateSettingsForm extends UpdateSettingsRequest
{
    public const TOGGLES = ['spending_alerts', 'recurring_suggestions', 'inflation_notifications'];

    public function rules()
    {
        $rules = parent::rules();
        // Bütçe dönemi Bütçeler sayfasından değişir.
        unset($rules['budget_start_day'], $rules['budget_start_shift']);
        $rules['payment_reminder_days'] = array_values(array_diff($rules['payment_reminder_days'], ['sometimes']));
        array_unshift($rules['payment_reminder_days'], 'required');
        foreach (self::TOGGLES as $field) {
            $rules[$field] = ['required', 'boolean'];
        }

        return $rules;
    }
}
