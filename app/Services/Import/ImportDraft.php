<?php

namespace App\Services\Import;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Web içe aktarmanın önizleme taslağı.
 *
 * Önizlenen satırlar sunucuda saklanır; kaydederken tarayıcı tutar, tarih ya
 * da tür göndermez, yalnızca hangi satırların alınacağını ve kategorileri
 * gönderir. Böylece tutar değiştirilemez ve istek küçük kalır (paylaşımlı
 * barındırmadaki max_input_vars sınırına takılmaz).
 *
 * - Kullanıcı başına tek taslak: yeni önizleme eskisinin yerine geçer.
 * - Önbellekte şifreli durur (uygulama anahtarıyla); süre DRAFT_TTL.
 * - Dosyanın kendisi saklanmaz; yalnızca ayrıştırılmış satırlar.
 * - Taslak, rastgele bir belirteçle eşleşmeden açılmaz: eski sekmedeki form
 *   yeni taslağı kaydedemez.
 */
final class ImportDraft
{
    public const DRAFT_TTL = 1800;

    /** @param  array<string, mixed>  $data */
    public static function put(int $userId, array $data): string
    {
        $token = Str::random(40);
        Cache::put(self::key($userId), Crypt::encryptString(serialize([...$data, 'token' => $token, 'user_id' => $userId])), self::DRAFT_TTL);

        return $token;
    }

    /** @return array<string, mixed>|null */
    public static function get(int $userId, ?string $token = null): ?array
    {
        $raw = Cache::get(self::key($userId));
        if (! is_string($raw)) {
            return null;
        }
        try {
            $data = unserialize(Crypt::decryptString($raw), ['allowed_classes' => false]);
        } catch (\Throwable) {
            return null;
        }
        if (! is_array($data) || ($data['user_id'] ?? null) !== $userId) {
            return null;
        }
        if ($token !== null && ! hash_equals((string) $data['token'], $token)) {
            return null;
        }

        return $data;
    }

    public static function forget(int $userId): void
    {
        Cache::forget(self::key($userId));
    }

    public static function lockName(int $userId): string
    {
        return 'import-commit:'.$userId;
    }

    private static function key(int $userId): string
    {
        return 'import-draft:'.$userId;
    }
}
