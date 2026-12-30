<?php

namespace App\Http\Resources\User;

use App\Models\User;
use App\Services\Insights\AccountSecurity;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class UserResource extends JsonResource
{
    public function toArray($request)
    {
        $security = AccountSecurity::summary($this->resource);

        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            /** Doğrulanmayı bekleyen yeni e-posta adresi; yoksa null. */
            'pending_email' => $this->pending_email,
            'profile_photo_url' => $this->profile_photo_url,
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $this->currency,
            /** @var 'tr'|'en' */
            'locale' => $this->locale,
            /** Son ödemeden kaç gün önce hatırlatılır; 0 kapalı. @var 0|1|2|3|5|7 */
            'payment_reminder_days' => (int) $this->payment_reminder_days,
            /** Bütçe döneminin ilk günü; 1 ve 'none' takvim ayıdır, 31 ayın son günü (ADR 0039). */
            'budget_start_day' => (int) $this->budget_start_day,
            /**
             * Başlangıç hafta sonu ya da sabit tatile gelirse ne olur.
             *
             * @var 'none'|'before'|'after'
             */
            'budget_start_shift' => (string) $this->budget_start_shift,
            /** Olağandışı harcama uyarısı açık mı (ADR 0026)? */
            'spending_alerts' => (bool) $this->spending_alerts,
            /** Düzenli ödeme bulununca kural önerisi bildirilsin mi (ADR 0027)? */
            'recurring_suggestions' => (bool) $this->recurring_suggestions,
            /** Yeni TÜFE açıklanınca kişisel enflasyon bildirilsin mi (ADR 0028)? */
            'inflation_notifications' => (bool) $this->inflation_notifications,
            /** Demo modunda açılmış geçici hesap: süresi dolunca silinir, adres ve parola değiştirilemez. */
            'is_demo' => (bool) $this->is_demo,
            /** Doğrulanmış iki adımlı doğrulama (TOTP) açık mı? */
            'two_factor_enabled' => $this->resource->hasTwoFactorEnabled(),
            /** Hesap güvenliği özeti. */
            'security' => [
                /** @var 'deletion'|'twoFactor'|'recoveryCodes'|'email'|null Sıradaki adım; yapılacak yoksa null. */
                'next' => $security['next'],
                /** @var int|null İki adımlı doğrulama kapalıysa null. */
                'recovery_codes_left' => $security['codesLeft'],
                'recovery_codes_total' => AccountSecurity::total(),
            ],
            /** Bu sunucuda hisse bölümü açık mı (ADR 0077)? */
            'stocks_enabled' => (bool) config('stocks.enabled'),
            /** Hesap silinmek üzere işaretlendiyse silineceği an (ISO 8601); değilse null. */
            'deletion_scheduled_for' => $this->deletion_scheduled_at?->toIso8601String(),
            'created_at' => $this->created_at,
        ];
    }
}
