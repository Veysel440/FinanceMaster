<?php

namespace App\Services\Insights;

use App\Actions\Auth\TwoFactor;
use App\Models\User;

/**
 * Hesap güvenliği özeti: dört denetim ve tek bir "sıradaki adım".
 *
 * Denetimler önem sırasıyla bakılır; ilk sorunlu olan sıradaki adım olur:
 * 1. silme bekliyor (hesap kaybolmak üzere);
 * 2. iki adımlı doğrulama kapalı;
 * 3. kurtarma kodu azaldı (açıkken LOW_CODES ya da daha az kaldı; hiç
 *    kalmadıysa telefon kaybında hesaba girilemez);
 * 4. e-posta değişikliği onay bekliyor.
 * Yalnızca kullanıcı satırındaki alanlar okunur; sorgu yapılmaz.
 */
final class AccountSecurity
{
    public const LOW_CODES = 2;

    /**
     * @return array{checks: array<string, bool>, codesLeft: int|null, next: string|null}
     */
    public static function summary(User $user): array
    {
        $twoFactor = $user->hasTwoFactorEnabled();
        $codesLeft = $twoFactor ? count($user->two_factor_recovery_codes ?? []) : null;

        // true: iyi durumda.
        $checks = [
            'deletion' => $user->deletion_scheduled_at === null,
            'twoFactor' => $twoFactor,
            'recoveryCodes' => ! $twoFactor || $codesLeft > self::LOW_CODES,
            'email' => $user->pending_email === null,
        ];

        $next = null;
        foreach ($checks as $key => $ok) {
            if (! $ok) {
                $next = $key;
                break;
            }
        }

        return ['checks' => $checks, 'codesLeft' => $codesLeft, 'next' => $next];
    }

    public static function total(): int
    {
        return TwoFactor::RECOVERY_CODE_COUNT;
    }
}
