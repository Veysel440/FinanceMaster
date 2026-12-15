<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Web karşılığı RestrictDemoAccount'un: demo hesabında hesap kimliğine ve
 * güvenliğine dokunan işlemler (e-posta, parola, fotoğraf, iki adımlı
 * doğrulama, veri hakları) kapalıdır. JSON yerine önceki sayfaya hata
 * iletisiyle döner; istek denetleyiciye hiç ulaşmaz.
 */
class RestrictDemoWeb
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_demo) {
            return back(fallback: route('profile.show'))->withErrors(['demo' => __('profile.demo.locked')]);
        }

        return $next($request);
    }
}
