<?php

namespace App\Services\Auth;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Şifresi doğru girilmiş ama ikinci adımı bekleyen giriş. Hem çerezli SPA hem
 * Bearer istemcileri için çalışsın diye oturuma değil önbelleğe yazılır:
 *
 * - Belirteç 64 karakter rastgeledir; önbellekte yalnızca SHA-256 özetiyle
 *   anahtarlanır.
 * - 5 dakika geçerlidir, en fazla 5 kod denemesine izin verir, başarıda
 *   silinir (tek kullanımlık).
 * - Aynı belirteçle eşzamanlı istekler bir kilitle sıraya sokulur.
 */
class TwoFactorChallenge
{
    public const TTL_SECONDS = 300;

    public const MAX_ATTEMPTS = 5;

    public function create(int $userId, string $deviceName): string
    {
        $token = Str::random(64);
        Cache::put($this->key($token), ['user_id' => $userId, 'device_name' => $deviceName], self::TTL_SECONDS);

        return $token;
    }

    /**
     * $verify kullanıcı kimliğini alır; başarılıysa bir değer, değilse null döndürür.
     *
     * @template T
     *
     * @param  Closure(int): (T|null)  $verify
     * @return array{result: T, user_id: int, device_name: string}
     *
     * @throws ValidationException
     */
    public function resolve(#[\SensitiveParameter] string $token, Closure $verify): array
    {
        $key = $this->key($token);
        $lock = Cache::lock($key.':lock', 10);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['code' => 'Önceki deneme işleniyor. Birkaç saniye sonra yeniden deneyin.']);
        }

        try {
            $data = Cache::get($key);
            if (! is_array($data) || ! isset($data['user_id'])) {
                throw $this->expired('Doğrulama süresi doldu. Yeniden giriş yapın.');
            }

            Cache::add($key.':attempts', 0, self::TTL_SECONDS);
            $attempts = (int) Cache::increment($key.':attempts');
            if ($attempts > self::MAX_ATTEMPTS) {
                $this->forget($key);
                throw $this->expired('Çok fazla hatalı deneme. Yeniden giriş yapın.');
            }

            $result = $verify((int) $data['user_id']);
            if ($result === null) {
                if ($attempts >= self::MAX_ATTEMPTS) {
                    $this->forget($key);
                    throw $this->expired('Çok fazla hatalı deneme. Yeniden giriş yapın.');
                }

                throw ValidationException::withMessages(['code' => 'Kod hatalı.']);
            }

            $this->forget($key);

            return [
                'result' => $result,
                'user_id' => (int) $data['user_id'],
                'device_name' => (string) ($data['device_name'] ?? 'api-token'),
            ];
        } finally {
            $lock->release();
        }
    }

    private function key(string $token): string
    {
        return 'two-factor-challenge:'.hash('sha256', $token);
    }

    private function forget(string $key): void
    {
        Cache::forget($key);
        Cache::forget($key.':attempts');
    }

    /** "challenge" alanındaki hata, ön yüze şifre adımına dönmesini söyler. */
    private function expired(string $message): ValidationException
    {
        return ValidationException::withMessages(['challenge' => $message]);
    }
}
