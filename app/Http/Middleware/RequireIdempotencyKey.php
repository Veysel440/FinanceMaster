<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `Idempotency-Key` başlığını zorunlu kılar (EnsureIdempotency'den önce).
 * Toplu ve geri alınamaz yazmalarda (SMS kaydı) ağ hatasından sonra
 * yeniden gönderilen istek ikinci kez işlenmesin.
 */
class RequireIdempotencyKey
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->header(EnsureIdempotency::HEADER) === null) {
            return response()->json([
                'message' => __('Bu istek için Idempotency-Key başlığı gerekli.'),
                'code' => 'idempotency_key_required',
            ], 428);
        }

        return $next($request);
    }
}
