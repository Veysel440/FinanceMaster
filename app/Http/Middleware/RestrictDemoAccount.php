<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Demo hesabının yapamayacağı işlemler: e-posta adresi, parola ve profil
 * fotoğrafı. Bunlar dışarıya e-posta göndermeye ya da sunucuya dosya
 * yüklemeye açılan kapılardır; demo hesabının finansal verisi ise serbestçe
 * değiştirilebilir.
 */
class RestrictDemoAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->is_demo) {
            return response()->json([
                'message' => 'Demo hesabında bu işlem kapalı. Kendi hesabınızı açarak kullanabilirsiniz.',
                'code' => 'demo_restricted',
                'request_id' => app()->bound('request_id') ? app('request_id') : null,
            ], 403);
        }

        return $next($request);
    }
}
