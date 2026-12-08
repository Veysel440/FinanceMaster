<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Açık bir oturumda "mevcut şifre" isteyen bütün uçların ortak sayacı
 * (şifre değiştirme, iki adımlı doğrulama, dışa aktarma, hesap silme,
 * e-posta değiştirme). Uç başına sınırlar ayrı sayıldığından, ele geçirilmiş
 * bir oturum uçları sırayla dolaşarak şifreyi tahmin edebiliyordu.
 *
 * 15 dakikada 5 yanlış şifre: oturumun ele geçirildiği varsayılır ve bütün
 * oturumlar (istekte bulunan dahil) kapatılır.
 */
final class PasswordAttempts
{
    public const MAX = 5;

    public const DECAY = 900;

    public function __construct(
        private Sessions $sessions,
        private AuditLogger $audit,
    ) {}

    public function failed(User $user): void
    {
        $key = 'current-password:'.$user->id;
        if (RateLimiter::increment($key, self::DECAY) < self::MAX) {
            return;
        }

        RateLimiter::clear($key);
        $this->sessions->endAll($user);

        $request = request();
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }

        $this->audit->account($user, 'user.sessions_ended_password_guessing');
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_GUESSING));
    }
}
