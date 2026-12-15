<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web sayfalarının dili: oturum açmış kullanıcının ayarı, yoksa ziyaretçinin
 * seçtiği "locale" çerezi, o da yoksa Türkçe. Yalnızca desteklenen değerler
 * kabul edilir; çerezdeki başka bir değer yok sayılır.
 */
class ResolveLocale
{
    public const SUPPORTED = ['tr', 'en'];

    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $candidates = [$request->user()?->locale, $request->cookie(self::COOKIE), 'tr'];

        foreach ($candidates as $locale) {
            if (in_array($locale, self::SUPPORTED, true)) {
                app()->setLocale($locale);
                break;
            }
        }

        return $next($request);
    }
}
