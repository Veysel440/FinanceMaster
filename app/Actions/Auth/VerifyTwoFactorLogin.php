<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Auth\AccountLockout;
use App\Services\Auth\TwoFactorChallenge;
use App\Services\AuthLogger;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;

/**
 * Girişin ikinci adımı: doğrulayıcı uygulamadaki kod ya da bir kurtarma kodu.
 * Belirteç başına 5 deneme yeni belirteçle aşılabilir; hesap başına sayaç
 * 15 dakikada 10 yanlış koddan sonra kilitler.
 *
 * "challenge" alanında dönen hata belirtecin geçersiz olduğunu söyler:
 * kullanıcı şifre adımına dönmelidir.
 */
class VerifyTwoFactorLogin
{
    public function __construct(
        private TwoFactorChallenge $challenges,
        private TwoFactor $twoFactor,
        private AccountLockout $lockout,
        private AuthLogger $authLogger,
    ) {}

    /**
     * @return array{user: User, device_name: string}
     *
     * @throws ValidationException
     * @throws ThrottleRequestsException Hesap geçici olarak kilitli.
     */
    public function handle(#[\SensitiveParameter] string $challenge, #[\SensitiveParameter] ?string $code, #[\SensitiveParameter] ?string $recoveryCode): array
    {
        $resolved = $this->challenges->resolve($challenge, function (int $userId) use ($code, $recoveryCode) {
            $user = User::find($userId);
            if ($user === null) {
                return null;
            }

            $this->lockout->reserveTwoFactor($user);

            if ($this->twoFactor->verifyForLogin($user, $code, $recoveryCode) === null) {
                $this->authLogger->twoFactorFailed($user->id);
                $this->lockout->twoFactorFailed($user);

                return null;
            }

            $this->lockout->twoFactorSucceeded($user);

            return $user;
        });

        return ['user' => $resolved['result'], 'device_name' => $resolved['device_name']];
    }
}
