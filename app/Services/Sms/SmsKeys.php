<?php

namespace App\Services\Sms;

use RuntimeException;

/**
 * Kullanıcıya özel HMAC izleri (ADR 0021).
 *
 * Kısa bir SMS'in düz SHA-256'sı tahminle bulunabilir: tutar, işyeri ve tarih
 * az seçeneklidir. İz, uygulama anahtarından (APP_KEY) kullanıcıya türetilmiş
 * bir anahtarla alınır; veritabanı sızsa bile anahtar olmadan SMS içeriği
 * denenemez, iki kullanıcının izleri de karşılaştırılamaz.
 *
 * APP_KEY değişirse eski izler tanınmaz: aynı SMS bir kez daha kaydedilebilir
 * ve öğrenilmiş kalıplar yeniden öğrenilir. Veri kaybı olmaz.
 */
final class SmsKeys
{
    /** @var array<int, string> */
    private array $keys = [];

    public function __construct(private ?string $appKey = null) {}

    /** Kaydedilen SMS'in izi (aynı SMS'in ikinci kez yazılmasını önler). */
    public function digest(int $userId, string $normalized): string
    {
        return hash_hmac('sha256', 'receipt|'.$normalized, $this->key($userId));
    }

    /** Kalıbın izi (öğrenilmiş kalıbı bulmak için). */
    public function fingerprint(int $userId, string $shape): string
    {
        return hash_hmac('sha256', 'pattern|'.$shape, $this->key($userId));
    }

    private function key(int $userId): string
    {
        if (isset($this->keys[$userId])) {
            return $this->keys[$userId];
        }
        $appKey = $this->appKey ?? (string) config('app.key');
        if ($appKey === '') {
            throw new RuntimeException('APP_KEY tanımlı değil.');
        }

        return $this->keys[$userId] = hash_hmac('sha256', 'sms-user|'.$userId, $appKey, true);
    }
}
