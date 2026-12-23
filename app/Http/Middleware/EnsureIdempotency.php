<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * İsteğe bağlı `Idempotency-Key` başlığıyla yazma isteklerini tekrar güvenli yapar.
 *
 * - Başlık yoksa istek olduğu gibi işlenir.
 * - İlk istek anahtarı kaydeder ve işlenir; başarılı (2xx) yanıt saklanır.
 * - Aynı anahtar + aynı gövde: işlenmez, saklı yanıt `Idempotent-Replayed: true` ile döner.
 * - Aynı anahtar + farklı gövde: 422 `idempotency_key_reused`.
 * - İlk istek hâlâ işleniyorsa: 409 `idempotency_in_progress`.
 * - İlk istek STALE_MINUTES içinde bitmediyse (süreç çöktü, yanıt yazılamadı)
 *   anahtar tek bir yeni isteğe devredilir; yoksa anahtar süresi dolana dek
 *   kilitli kalırdı. Süre, PHP istek zaman aşımından çok uzundur.
 * - Başarısız (2xx olmayan) yanıt saklanmaz; anahtar serbest kalır, düzeltilmiş
 *   istek aynı anahtarla yeniden gönderilebilir.
 *
 * Anahtar kullanıcıya özeldir: başka kullanıcının anahtarıyla çakışmaz.
 */
class EnsureIdempotency
{
    public const HEADER = 'Idempotency-Key';

    /** Bu süreden eski, tamamlanmamış anahtar yarıda kalmış sayılır. */
    public const STALE_MINUTES = 10;

    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->header(self::HEADER);

        if ($key === null || $request->user() === null) {
            return $next($request);
        }

        if (! preg_match('/^[\x21-\x7E]{1,255}$/', $key)) {
            return $this->error(422, 'idempotency_key_invalid', __('Idempotency-Key 1-255 karakterlik, boşluksuz ASCII olmalı.'));
        }

        $hash = hash('sha256', $request->method().' '.$request->path().' '.json_encode($request->all()));

        try {
            $record = IdempotencyKey::create([
                'user_id' => $request->user()->id,
                'key' => $key,
                'request_hash' => $hash,
            ]);
        } catch (UniqueConstraintViolationException) {
            $record = $this->takeOverStale($request->user()->id, $key, $hash);
            if ($record === null) {
                return $this->replay($request->user()->id, $key, $hash);
            }
        }

        return $this->process($record, $request, $next);
    }

    private function process(IdempotencyKey $record, Request $request, Closure $next): Response
    {
        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $record->delete();

            throw $e;
        }

        if ($response->isSuccessful()) {
            $record->update([
                'status_code' => $response->getStatusCode(),
                'response_body' => $response->getContent(),
                'completed_at' => now(),
            ]);
        } else {
            $record->delete();
        }

        return $response;
    }

    /**
     * Yarıda kalmış anahtarı koşullu bir UPDATE ile sahiplenir: aynı anda gelen
     * iki yeniden deneme olsa da yalnızca biri satırı güncelleyebilir.
     */
    private function takeOverStale(int $userId, string $key, string $hash): ?IdempotencyKey
    {
        $existing = IdempotencyKey::where('user_id', $userId)->where('key', $key)->first();
        if (! $existing
            || $existing->completed_at !== null
            || ! hash_equals($existing->request_hash, $hash)
            || $existing->created_at->greaterThan(now()->subMinutes(self::STALE_MINUTES))) {
            return null;
        }

        $taken = IdempotencyKey::whereKey($existing->id)
            ->whereNull('completed_at')
            ->where('created_at', $existing->created_at)
            ->update(['created_at' => now()]);

        return $taken === 1 ? $existing->refresh() : null;
    }

    private function replay(int $userId, string $key, string $hash): Response
    {
        $existing = IdempotencyKey::where('user_id', $userId)->where('key', $key)->first();

        if (! $existing) {
            // Yarış: diğer istek başarısız olup anahtarı az önce bıraktı.
            return $this->error(409, 'idempotency_in_progress', __('Aynı anahtarlı istek işleniyor; biraz sonra tekrar dene.'));
        }

        if (! hash_equals($existing->request_hash, $hash)) {
            return $this->error(422, 'idempotency_key_reused', __('Bu Idempotency-Key farklı bir istekle kullanılmış.'));
        }

        if ($existing->completed_at === null) {
            return $this->error(409, 'idempotency_in_progress', __('Aynı anahtarlı istek işleniyor; biraz sonra tekrar dene.'));
        }

        return response((string) $existing->response_body, (int) $existing->status_code)
            ->header('Content-Type', 'application/json')
            ->header('Idempotent-Replayed', 'true');
    }

    private function error(int $status, string $code, string $message): JsonResponse
    {
        return response()->json([
            'message' => $message,
            'code' => $code,
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
        ], $status);
    }
}
