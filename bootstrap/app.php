<?php

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\ApiLoggingMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\ResolveLocale;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\WebSecurityHeaders;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Hata izinde yöntem argümanları (şifre, SMS metni, tutar) günlüğe yazılmasın; paylaşımlı barındırmada php.ini'ye güvenilmez.
ini_set('zend.exception_ignore_args', '1');

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        apiPrefix: 'api/v1',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Next.js SPA, SANCTUM_STATEFUL_DOMAINS içindeki origin'den gelen
        // isteklerde session cookie + CSRF ile kimlik doğrular.
        $middleware->statefulApi();

        // Oturumsuz istek: API her zaman 401 JSON döner (Accept başlığı olmasa da);
        // web sayfaları giriş sayfasına yönlendirir.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') || $request->expectsJson()
            ? null
            : route('login'));
        $middleware->redirectUsersTo(fn () => route('dashboard'));

        $middleware->web(prepend: [
            // En dışta: oturum ve CSRF hatalarının yanıtları da başlıkları alır.
            WebSecurityHeaders::class,
        ], append: [
            ResolveLocale::class,
        ]);

        $middleware->api(prepend: [
            // En dışta: kimlik doğrulama gibi öne alınan ara katmanların hata
            // yanıtları da (401, 419, 429) güvenlik başlıklarını alır.
            SecurityHeaders::class,
            RequestIdMiddleware::class,
            ApiLoggingMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // API hataları tek zarfla döner: { message, code, errors?, request_id }.
        $exceptions->render(new ApiExceptionRenderer);

        $exceptions->report(function (Throwable $e) {
            // Skip validation + model-not-found noise; these are normal
            // 4xx flows that ApiLoggingMiddleware already records.
            if ($e instanceof ValidationException
                || $e instanceof ModelNotFoundException) {
                return;
            }

            // Sorgu hatasının iletisi kullanıcının verisini taşır (değerler, "Duplicate entry '…'").
            // Yalnızca kod ve yer tutuculu SQL yazılır; Laravel'in kendi kaydı da bu yüzden durur.
            $query = $e;
            while ($query !== null && ! $query instanceof QueryException) {
                $query = $query->getPrevious();
            }
            $context = [
                'request_id' => app()->bound('request_id') ? app('request_id') : null,
                'exception' => get_class($e),
                'message' => $query === null ? $e->getMessage() : 'SQLSTATE '.implode(' ', array_slice($query->errorInfo ?? [$query->getCode()], 0, 2)).': '.mb_strimwidth($query->getSql(), 0, 2000, '…'),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'url' => optional(request())->url(), // Sorgu dizesi belirteç ve arama metni taşıyabilir.
                'user_id' => optional(optional(request())->user())->id,
                'trace' => collect($e->getTrace())
                    ->take(5)
                    ->map(fn ($t) => ($t['file'] ?? '?').':'.($t['line'] ?? '?'))
                    ->toArray(),
            ];
            Log::channel('error_log')->error('EXCEPTION', $context);
            if ($query !== null) {
                Log::error('EXCEPTION', $context);

                return false;
            }
        });
    })->create();
