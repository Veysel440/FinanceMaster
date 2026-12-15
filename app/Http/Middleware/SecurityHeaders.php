<?php

namespace App\Http\Middleware;

use App\Support\Hsts;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API yanıtlarına güvenlik başlıkları ekler. API yalnızca JSON döndürür:
 * hiçbir yanıt çerçeve içinde açılmamalı, içerik türü tahmin edilmemeli ve
 * finansal veri ara önbelleklerde (proxy, tarayıcı diski) saklanmamalıdır.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = $response->headers;
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'no-referrer');
        // JSON yanıtı tarayıcıda belge olarak açılsa bile hiçbir şey yükleyip çalıştıramaz.
        $headers->set('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");

        // Kimliği doğrulanmış yanıtlar kişisel finansal veri taşır: hiçbir yerde saklanmaz.
        if ($request->user() !== null) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        // HSTS yalnızca HTTPS üzerinden anlamlıdır; düz HTTP'de tarayıcı yok sayar.
        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', Hsts::value($request));
        }

        return $response;
    }
}
