<?php

namespace App\Http\Middleware;

use App\Models\IdempotencyKey;
use Closure;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Para hareketi oluşturan web formları bir kez işlenir (API'deki
 * Idempotency-Key'in web karşılığı).
 *
 * Form, sayfa her çizildiğinde yeni bir belirteç taşır (<x-form-once />).
 * Belirteç idempotency_keys tablosuna "web:" önekiyle yazılır; benzersiz
 * kısıt, aynı anda gelen iki gönderimden (çift tıklama, yeniden gönderme)
 * yalnızca birinin geçmesini veritabanı düzeyinde garanti eder.
 *
 * - Başarılı gönderim (istisnasız, < 400): hedef adres saklanır. Aynı
 *   belirteç yeniden gelirse kayıt yinelenmez; kullanıcı o adrese gider.
 * - Başarısız gönderim (doğrulama hatası vb.): belirteç bırakılır, düzeltilen
 *   form yeniden gönderilebilir.
 * - İlk gönderim sürüyorsa ikincisi beklemeden forma döner.
 */
class SubmitOnce
{
    public const FIELD = '_once';

    /** Bu süreden eski, bitmemiş kayıt yarıda kalmış sayılır (EnsureIdempotency ile aynı). */
    private const STALE_MINUTES = EnsureIdempotency::STALE_MINUTES;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        $token = $request->input(self::FIELD);
        if (! is_string($token) || preg_match('/^[A-Za-z0-9]{40}$/', $token) !== 1) {
            return $this->backToForm($request, __('web.forms.expired'));
        }

        $key = 'web:'.$token;
        $hash = hash('sha256', $request->method().' '.$request->path().' '.json_encode($request->except(['_token', self::FIELD])));

        try {
            $record = IdempotencyKey::create(['user_id' => $user->id, 'key' => $key, 'request_hash' => $hash]);
        } catch (UniqueConstraintViolationException) {
            $record = $this->takeOverStale($user->id, $key, $hash);
            if ($record === null) {
                return $this->duplicate($request, $user->id, $key, $hash);
            }
        }

        try {
            $response = $next($request);
        } catch (Throwable $e) {
            $record->delete();
            throw $e;
        }

        $failed = (property_exists($response, 'exception') && $response->exception !== null) || $response->getStatusCode() >= 400;
        if ($failed || ! $response instanceof RedirectResponse) {
            $record->delete();

            return $response;
        }

        $record->update([
            'status_code' => $response->getStatusCode(),
            'response_body' => $response->getTargetUrl(),
            'completed_at' => now(),
        ]);

        return $response;
    }

    private function duplicate(Request $request, int $userId, string $key, string $hash): Response
    {
        $existing = IdempotencyKey::where('user_id', $userId)->where('key', $key)->first();

        if ($existing === null || $existing->completed_at === null) {
            // İlk gönderim hâlâ işleniyor (ya da az önce başarısız olup belirteci bıraktı).
            return $this->backToForm($request, __('web.forms.inProgress'));
        }

        if (! hash_equals($existing->request_hash, $hash)) {
            // Geri dönülüp değiştirilen eski form: yeni form yeni belirteçle çizilir.
            return $this->backToForm($request, __('web.forms.reused'));
        }

        return redirect()->to((string) $existing->response_body)->with('status', __('web.forms.alreadySaved'));
    }

    private function takeOverStale(int $userId, string $key, string $hash): ?IdempotencyKey
    {
        $existing = IdempotencyKey::where('user_id', $userId)->where('key', $key)->first();
        if ($existing === null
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

    private function backToForm(Request $request, string $message): RedirectResponse
    {
        return back()->withInput($request->except(['_token', self::FIELD]))->withErrors(['form' => $message]);
    }
}
