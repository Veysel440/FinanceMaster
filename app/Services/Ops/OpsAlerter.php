<?php

namespace App\Services\Ops;

use App\Notifications\OpsAlertNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Throwable;

/**
 * İşletim sorunlarını günlüğe yazar ve yöneticiye e-postayla bildirir.
 *
 * Her sorun günlüğe yazılır; e-posta aynı konu için saatte bir gider (her
 * dakika çalışan bir görev bozulunca saatte 60 e-posta gelmesin). Konu
 * anahtarı görev ya da iş adıdır.
 */
final class OpsAlerter
{
    /**
     * @param  array<string, mixed>  $context  Günlüğe yazılır; kişisel veri içermemeli.
     * @param  list<string>  $lines  E-postanın gövdesi.
     */
    public function alert(string $code, string $topic, string $subject, array $lines, array $context = []): void
    {
        Log::channel('error_log')->error($code, $context);

        $to = (string) config('ops.alert_email');
        if ($to === '') {
            return;
        }

        $minutes = max(1, (int) config('ops.alert_throttle_minutes', 60));
        if (! Cache::add('ops:alert:'.hash('sha256', $topic), true, $minutes * 60)) {
            return;
        }

        try {
            Notification::route('mail', $to)->notifyNow(new OpsAlertNotification($subject, $lines));
        } catch (Throwable $e) {
            Log::channel('error_log')->error('OPS_ALERT_FAILED', ['exception' => $e::class]);
        }
    }
}
