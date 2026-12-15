<?php

namespace App\Http\Middleware;

use App\Support\Hsts;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web sayfaları için güvenlik başlıkları ve İçerik Güvenliği Politikası.
 *
 * Her istekte yeni bir nonce üretilir; Vite etiketleri ve düzendeki satır içi
 * betikler bu nonce'u taşır. Sayfaya bir yolla HTML sızsa bile nonce'u
 * bilmediği için hiçbir betik çalışmaz. Alpine'in CSP sürümü eval kullanmaz;
 * 'unsafe-eval' gerekmez.
 */
class WebSecurityHeaders
{
    private const NONCE = 'csp_nonce';

    /** Bu isteğin nonce değeri; ara katmandan geçmeyen istekte boş. */
    public static function nonce(): string
    {
        $nonce = request()->attributes->get(self::NONCE);

        return is_string($nonce) ? $nonce : '';
    }

    public function handle(Request $request, Closure $next): Response
    {
        // Nonce burada üretilir ve hem Vite etiketlerine hem de istek özniteliğine
        // verilir; görünümler onu tek yerden okur (WebSecurityHeaders::nonce()).
        $nonce = base64_encode(random_bytes(18));
        Vite::useCspNonce($nonce);
        $request->attributes->set(self::NONCE, $nonce);

        $response = $next($request);

        $headers = $response->headers;
        $headers->set('Content-Security-Policy', self::policy($nonce, Vite::isRunningHot() ? self::devServerOrigin() : null));
        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('X-Frame-Options', 'DENY');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');

        // Oturum açmış sayfalar kişisel finansal veri taşır: hiçbir yerde saklanmaz.
        if ($request->user() !== null) {
            $headers->set('Cache-Control', 'no-store, private');
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', Hsts::value($request));
        }

        return $response;
    }

    public static function policy(string $nonce, ?string $devOrigin = null): string
    {
        // Nonce başlığa olduğu gibi yazılır; bozuk bir değer yönerge enjeksiyonuna yol açmasın.
        if (preg_match('/^[A-Za-z0-9+\/]{16,}={0,2}$/', $nonce) !== 1) {
            throw new \InvalidArgumentException('Geçersiz CSP nonce değeri.');
        }

        $dev = $devOrigin !== null ? ' '.$devOrigin : '';
        $devSocket = $devOrigin !== null ? ' '.preg_replace('#^http#', 'ws', $devOrigin) : '';

        $directives = [
            'default-src' => "'self'",
            'script-src' => "'self' 'nonce-{$nonce}' 'strict-dynamic'".$dev,
            // style="..." özellikleri (çubuk genişlikleri, grafik) sunucuda yazılır;
            // nonce bunları kapsamaz. Stil enjeksiyonu betik çalıştıramaz.
            'style-src' => "'self' 'unsafe-inline'".$dev,
            // data: 2FA karekodu.
            'img-src' => "'self' data:",
            'font-src' => "'self'".$dev,
            'connect-src' => "'self'".$dev.$devSocket,
            'object-src' => "'none'",
            'base-uri' => "'none'",
            'form-action' => "'self'",
            'frame-ancestors' => "'none'",
            'frame-src' => "'none'",
            'worker-src' => "'self'",
            'manifest-src' => "'self'",
        ];

        return implode('; ', array_map(fn ($name, $value) => "{$name} {$value}", array_keys($directives), $directives));
    }

    /** Yerel geliştirmede Vite sunucusunun kökeni (public/hot dosyasından). */
    private static function devServerOrigin(): ?string
    {
        $hot = @file_get_contents(public_path('hot'));
        $parts = $hot === false ? false : parse_url(trim($hot));

        return is_array($parts) && isset($parts['scheme'], $parts['host'])
            ? $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')
            : null;
    }
}
