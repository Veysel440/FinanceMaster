<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Oturum açmış kullanıcının dil ayarını (tr/en) uygular; doğrulama ve
 * hata mesajları bu dilde döner. Oturum yoksa isteğin `locale` alanı, o da
 * yoksa APP_LOCALE kullanılır.
 */
class SetUserLocale
{
    private const SUPPORTED = ['tr', 'en'];

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->user()->locale ?? $request->input('locale');

        if (in_array($locale, self::SUPPORTED, true)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }
}
