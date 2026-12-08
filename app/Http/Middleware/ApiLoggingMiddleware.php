<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Writes one structured 'API_REQUEST' entry per HTTP request with duration,
 * status, user_id and the shape of the request. Emits a 'SLOW_REQUEST'
 * warning when the round-trip exceeds 1000ms.
 *
 * Günlüğe kişisel veri yazılmaz (KVKK): sorgu dizesi ve gövdede alan adları
 * kalır (hata ayıklamak için), değerler yalnızca kişisel olmayan küçük bir
 * alan listesinde (sayfa, tür, para birimi, kimlik numaraları…) ve kısa bir
 * kod biçimindeyse yazılır. Ad, e-posta, arama metni, açıklama, kural deseni
 * gibi her şey [REDACTED] olur. Eskiden bütün gövde ve tam adres
 * (?search=...) yazılıyordu.
 *
 * Login / register / password / two-factor / e-posta onay / SMS gövdeleri alan
 * adı bile yazılmadan tamamen gizlenir.
 */
class ApiLoggingMiddleware
{
    /**
     * Path fragments whose request body must never be logged.
     * 'sms': banka SMS'i metni hiçbir yere yazılmaz (ADR 0021).
     */
    private const SENSITIVE_PATHS = ['login', 'register', 'password', 'photo', 'two-factor', 'email-change', 'sms'];

    /** Değeri yazılabilecek, kişisel olmayan alanlar. "_id" ile bitenler de. */
    private const VALUE_FIELDS = [
        'page', 'per_page', 'type', 'currency', 'locale', 'status', 'sort', 'direction',
        'period', 'month', 'year', 'action', 'source', 'format', 'interval', 'frequency',
        'include', 'scope',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $startedAt = microtime(true);

        /** @var Response $response */
        $response = $next($request);

        $durationMs = (int) ((microtime(true) - $startedAt) * 1000);
        $isSensitive = $this->isSensitivePath($request->path());
        $requestId = app()->bound('request_id') ? app('request_id') : null;
        $userId = optional($request->user())->id;

        Log::channel('api')->info('API_REQUEST', [
            'request_id' => $requestId,
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'query' => $this->shape($request->query->all()),
            'route' => optional($request->route())->getName(),
            'user_id' => $userId,
            'ip' => $request->ip(),
            'user_agent' => $request->userAgent(),
            'status' => $response->getStatusCode(),
            'duration_ms' => $durationMs,
            'request_body' => $isSensitive ? '[REDACTED]' : $this->shape($request->request->all()),
        ]);

        if ($durationMs > 1000) {
            Log::channel('api')->warning('SLOW_REQUEST', [
                'request_id' => $requestId,
                'path' => '/'.ltrim($request->path(), '/'),
                'duration_ms' => $durationMs,
                'user_id' => $userId,
            ]);
        }

        return $response;
    }

    private function isSensitivePath(string $path): bool
    {
        foreach (self::SENSITIVE_PATHS as $needle) {
            if (str_contains($path, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Alan adlarını korur, değerleri gizler. İç içe diziler yalnızca bir
     * düzey açılır; daha derini (ya da liste) eleman sayısıyla yazılır.
     *
     * @param  array<array-key, mixed>  $data
     * @return array<array-key, mixed>
     */
    private function shape(array $data, int $depth = 0): array
    {
        $out = [];
        foreach (array_slice($data, 0, 50, true) as $key => $value) {
            if (is_array($value)) {
                $out[$key] = $depth === 0 && ! array_is_list($value)
                    ? $this->shape($value, 1)
                    : '[array:'.count($value).']';

                continue;
            }

            $out[$key] = $this->safeValue((string) $key, $value);
        }

        return $out;
    }

    private function safeValue(string $key, mixed $value): mixed
    {
        $allowed = in_array($key, self::VALUE_FIELDS, true) || str_ends_with($key, '_id') || str_starts_with($key, 'is_');
        if (! $allowed) {
            return '[REDACTED]';
        }
        if ($value === null || is_bool($value) || is_int($value)) {
            return $value;
        }

        return is_string($value) && preg_match('/^[A-Za-z0-9_.:-]{0,32}$/', $value) === 1 ? $value : '[REDACTED]';
    }
}
