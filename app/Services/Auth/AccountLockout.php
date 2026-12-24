<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Hesap başına deneme sayaçları. IP başına sınırlar tek bir hesabın çok
 * sayıda adresten denenmesini durdurmaz; bu sayaçlar hesabın kendisine
 * bağlıdır.
 *
 * Her deneme doğrulamadan önce sayaçtan bir hak ayırır (atomik artış):
 * aynı anda gelen yüzlerce istek de sınırı aşamaz. Başarılı girişte ayrılan
 * hak geri verilir, böylece sayaç yalnızca başarısız denemeleri sayar.
 */
final class AccountLockout
{
    public const LOGIN_MAX = 30;

    public const LOGIN_DECAY = 3600;

    public const LOGIN_WARN_AT = 10;

    public const TWO_FACTOR_MAX = 10;

    public const TWO_FACTOR_DECAY = 900;

    /** Şifre denemesi için hak ayırır; hesap kilitliyse 429. */
    public function reserveLogin(string $email): void
    {
        $this->reserve($this->loginKey($email), self::LOGIN_MAX, self::LOGIN_DECAY);
    }

    public function loginSucceeded(string $email): void
    {
        RateLimiter::decrement($this->loginKey($email), self::LOGIN_DECAY);
    }

    /** Şifre sıfırlandıktan sonra: hesabın sahibi adresine erişimini kanıtladı. */
    public function clearLogin(string $email): void
    {
        RateLimiter::clear($this->loginKey($email));
    }

    /** Sahibine bir kez haber verilir: sayaç uyarı eşiğine tam ulaştığında. */
    public function loginFailed(string $email, ?User $user): void
    {
        if ($user !== null && RateLimiter::attempts($this->loginKey($email)) === self::LOGIN_WARN_AT) {
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::FAILED_LOGINS));
        }
    }

    /** İkinci adım kodu için hak ayırır; 15 dakikada 10 yanlış koddan sonra 429. */
    public function reserveTwoFactor(User $user): void
    {
        $this->reserve($this->twoFactorKey($user), self::TWO_FACTOR_MAX, self::TWO_FACTOR_DECAY);
    }

    public function twoFactorSucceeded(User $user): void
    {
        RateLimiter::clear($this->twoFactorKey($user));
    }

    public function twoFactorFailed(User $user): void
    {
        if (RateLimiter::attempts($this->twoFactorKey($user)) === self::TWO_FACTOR_MAX) {
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::TWO_FACTOR_LOCKED));
        }
    }

    private function reserve(string $key, int $max, int $decay): void
    {
        if (RateLimiter::increment($key, $decay) > $max) {
            throw new ThrottleRequestsException(
                __('Bu hesap için çok fazla hatalı deneme yapıldı. Biraz bekleyip yeniden deneyin.'),
                null,
                ['Retry-After' => (string) max(1, RateLimiter::availableIn($key))],
            );
        }
    }

    private function loginKey(string $email): string
    {
        return 'login-account:'.hash('sha256', mb_strtolower(trim($email)));
    }

    private function twoFactorKey(User $user): string
    {
        return 'two-factor-account:'.$user->id;
    }
}
