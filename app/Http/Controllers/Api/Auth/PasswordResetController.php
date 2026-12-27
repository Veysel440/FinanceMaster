<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\ResetPassword;
use App\Http\Controllers\Controller;
use App\Jobs\SendPasswordResetLink;
use App\Services\AuthLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/** "Şifremi unuttum": oturum gerektirmez, iki uç da hız sınırlıdır. */
class PasswordResetController extends Controller
{
    public function __construct(private AuthLogger $authLogger) {}

    /**
     * Sıfırlama bağlantısı ister. Adres kayıtlı olsun olmasın aynı yanıt döner.
     */
    public function forgot(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            /** Hata iletilerinin dili. */
            'locale' => ['sometimes', 'in:tr,en'],
        ]);

        SendPasswordResetLink::dispatch(mb_strtolower($validated['email']));
        $this->authLogger->passwordResetRequested();

        return response()->json([
            'message' => __('Bu adrese kayıtlı bir hesap varsa şifre sıfırlama bağlantısı gönderildi.'),
        ]);
    }

    /**
     * E-postadaki bağlantıyla yeni şifre belirler. Oturum açmaz; kullanıcı yeni
     * şifresiyle (ve açıksa iki adımlı doğrulamayla) giriş yapar.
     */
    public function reset(Request $request, ResetPassword $reset): JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', 'max:255', Password::defaults()],
        ]);

        $user = $reset->reset(mb_strtolower($validated['email']), $validated['token'], $validated['password']);
        $this->authLogger->passwordReset($user->id);

        return response()->json([
            'message' => __('Şifren yenilendi. Yeni şifrenle giriş yapabilirsin.'),
        ]);
    }
}
