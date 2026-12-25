<?php

namespace App\Services\Market;

use Closure;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Piyasa kaynaklarına giden istek. Yalnızca https, yönlendirme izlenmez, yanıt
 * boyutu sınırlıdır. Hata metnine tam adres ve özgün istisna yazılmaz.
 */
final class MarketHttp
{
    private const MAX_BYTES = 262_144;

    /** @param  int|null  $patience  Yavaş kaynak için bağlantı ve yanıt süresi (saniye); yalnızca arka planda. */
    public function get(string $url, ?int $patience = null): string
    {
        return $this->send($url, $patience, fn (PendingRequest $request) => $request->get($url));
    }

    /** @param  array<string, string>  $body */
    public function postJson(string $url, array $body, ?int $patience = null): string
    {
        return $this->send($url, $patience, fn (PendingRequest $request) => $request->post($url, $body));
    }

    /** @param  Closure(PendingRequest): Response  $call */
    private function send(string $url, ?int $patience, Closure $call): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('Fiyat kaynağının adresi https ile başlamalı.');
        }

        try {
            $response = $call(Http::withUserAgent((string) config('market.user_agent'))
                ->withoutRedirecting()
                ->connectTimeout($patience ?? 3)
                ->timeout($patience ?? (int) config('market.timeout', 5)));
            $status = $response->status();
            $body = $response->body();
        } catch (Throwable $e) {
            throw new RuntimeException("{$host} yanıt vermedi (".class_basename($e).').');
        }

        if ($status !== 200) {
            throw new RuntimeException("{$host} yanıtı başarısız: HTTP {$status}.", $status);
        }
        if (strlen($body) > self::MAX_BYTES) {
            throw new RuntimeException("{$host} yanıtı çok büyük.");
        }

        return $body;
    }
}
