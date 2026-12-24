<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Services\Auth\AccountLockout;
use App\Services\AuthLogger;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Girişin ilk adımı: e-posta ve şifre. API ve web oturumu aynı kuralları
 * kullanır:
 *
 * - Hesap başına deneme sayacı (IP'den bağımsız); var olmayan adres de sayılır,
 *   kilit yanıtı hesabın varlığını ele vermez.
 * - Hesap yoksa da bir şifre özeti denetlenir; yanıt süresi adresin kayıtlı
 *   olup olmadığını ele vermez.
 *
 * Başarılı girişin günlüğü çağırana kalır: iki adımlı doğrulama açıksa giriş
 * henüz tamamlanmamıştır.
 */
class VerifyLoginCredentials
{
    public function __construct(
        private AccountLockout $lockout,
        private AuthLogger $authLogger,
    ) {}

    /**
     * @throws ValidationException Bilgiler hatalı.
     * @throws ThrottleRequestsException Hesap geçici olarak kilitli.
     */
    public function handle(string $email, #[\SensitiveParameter] string $password): User
    {
        $this->lockout->reserveLogin($email);

        $user = User::where('email', $email)->first();
        $valid = Hash::check($password, $user->password ?? self::dummyHash());

        if (! $user || ! $valid) {
            $this->authLogger->loginFailed($email);
            $this->lockout->loginFailed($email, $user);

            throw ValidationException::withMessages([
                'email' => __('E-posta veya şifre hatalı.'),
            ]);
        }

        $this->lockout->loginSucceeded($email);

        return $user;
    }

    /**
     * Var olmayan hesap için denetlenecek özet: geçerli sürücü ve maliyetle
     * bir kez üretilir, önbellekte kalır (her istekte üretmek süreyi
     * ikiye katlar ve yine ele verirdi).
     */
    private static function dummyHash(): string
    {
        $key = 'auth:dummy-hash:'.md5((string) json_encode([config('hashing.driver'), config('hashing.bcrypt.rounds'), config('hashing.argon')]));

        return (string) Cache::rememberForever($key, fn () => Hash::make(bin2hex(random_bytes(16))));
    }
}
