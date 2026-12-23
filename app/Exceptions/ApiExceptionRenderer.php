<?php

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * API hata zarfı: her hata aynı biçimde döner.
 *
 *   { "message": "...", "code": "validation_failed", "errors": {...}, "request_id": "..." }
 *
 * "code" makine için sabit bir anahtardır; "message" kullanıcıya gösterilebilir.
 * Beklenmeyen hatalarda ayrıntı yalnızca APP_DEBUG açıkken eklenir.
 */
class ApiExceptionRenderer
{
    public static function shouldRender(Request $request): bool
    {
        return $request->is('api/*') || $request->expectsJson();
    }

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldRender($request)) {
            return null;
        }

        [$status, $code, $message, $errors] = $this->describe($e);

        $body = ['message' => $message, 'code' => $code];
        if ($errors !== null) {
            $body['errors'] = $errors;
        }
        if (app()->bound('request_id')) {
            $body['request_id'] = app('request_id');
        }
        if ($status >= 500 && config('app.debug')) {
            $body['debug'] = ['exception' => $e::class, 'message' => $e->getMessage()];
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return response()->json($body, $status, $headers);
    }

    /** @return array{0:int,1:string,2:string,3:array<string,array<int,string>>|null} */
    private function describe(Throwable $e): array
    {
        return match (true) {
            $e instanceof ValidationException => [422, 'validation_failed', $e->getMessage(), $e->errors()],
            $e instanceof AuthenticationException => [401, 'unauthenticated', __('Oturum açman gerekiyor.'), null],
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => [403, 'forbidden', $this->messageOr($e, __('Bu işlem için yetkin yok.')), null],
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => [404, 'not_found', $this->notFoundMessage($e), null],
            $e instanceof MethodNotAllowedHttpException => [405, 'method_not_allowed', __('Bu adres bu yöntemi desteklemiyor.'), null],
            $e instanceof TokenMismatchException => [419, 'csrf_mismatch', __('Oturum süresi doldu; sayfayı yenileyip tekrar dene.'), null],
            $e instanceof ThrottleRequestsException => [429, 'too_many_requests', __('Çok fazla istek gönderildi; biraz bekleyip tekrar dene.'), null],
            $e instanceof DomainConflict => [409, $e->errorCode, $e->getMessage(), null],
            $e instanceof HttpExceptionInterface => [$e->getStatusCode(), $this->codeForStatus($e->getStatusCode()), $this->messageOr($e, __('İstek işlenemedi.')), null],
            default => [500, 'server_error', __('Beklenmeyen bir hata oluştu.'), null],
        };
    }

    private function messageOr(Throwable $e, string $fallback): string
    {
        $message = trim($e->getMessage());

        // Çerçevenin varsayılan İngilizce mesajları yerine Türkçe karşılık.
        return $message === '' || $message === 'This action is unauthorized.' ? $fallback : $message;
    }

    private function notFoundMessage(Throwable $e): string
    {
        // Rota bulunamadı / model bulunamadı mesajları iç ayrıntı içerir; dışarıya sade mesaj verilir.
        return __('Kayıt bulunamadı.');
    }

    private function codeForStatus(int $status): string
    {
        return match ($status) {
            400 => 'bad_request',
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            409 => 'conflict',
            419 => 'csrf_mismatch',
            422 => 'validation_failed',
            429 => 'too_many_requests',
            503 => 'service_unavailable',
            default => $status >= 500 ? 'server_error' : 'http_error',
        };
    }
}
