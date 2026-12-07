<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\TwoFactor;
use App\Actions\Demo\StartDemoSession;
use App\Http\Controllers\Controller;
use App\Http\Resources\User\UserResource;
use App\Models\User;
use App\Services\Auth\TwoFactorChallenge;
use App\Services\AuthLogger;
use App\Services\Demo\DemoData;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * İki istemci türünü destekler:
 *
 * - Birinci taraf SPA (Next.js): Sanctum'un stateful akışı. İstek
 *   SANCTUM_STATEFUL_DOMAINS içindeki bir origin'den geldiğinde oturum
 *   açılır, HttpOnly session cookie'si kullanılır ve yanıtta token dönmez.
 * - Diğer istemciler (mobil, script, testler): Bearer token üretilir.
 */
class ApiAuthController extends Controller
{
    public function __construct(
        protected AuthLogger $authLogger
    ) {}

    public function login(Request $request, TwoFactorChallenge $challenges): JsonResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $this->authLogger->loginFailed($credentials['email']);

            throw ValidationException::withMessages([
                'email' => 'E-posta veya şifre hatalı.',
            ]);
        }

        $deviceName = $credentials['device_name'] ?? 'api-token';

        // İki adımlı doğrulama açıksa oturum henüz açılmaz: kısa ömürlü bir
        // doğrulama belirteci döner, giriş POST /two-factor-challenge ile tamamlanır.
        if ($user->hasTwoFactorEnabled()) {
            $this->authLogger->twoFactorChallenged($user->id);

            return response()->json(['data' => [
                'two_factor' => true,
                'challenge' => $challenges->create($user->id, $deviceName),
                'expires_in' => TwoFactorChallenge::TTL_SECONDS,
            ]]);
        }

        $this->authLogger->loginSuccess($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, $deviceName);
    }

    /**
     * Girişin ikinci adımı: doğrulayıcı uygulamadaki 6 haneli kod ya da bir
     * kurtarma kodu. "challenge" alanında hata dönerse belirteç geçersizdir ve
     * kullanıcı yeniden şifresiyle giriş yapmalıdır.
     */
    public function twoFactorChallenge(Request $request, TwoFactorChallenge $challenges, TwoFactor $twoFactor): JsonResponse
    {
        $validated = $request->validate([
            'challenge' => ['required', 'string', 'max:128'],
            'code' => ['nullable', 'required_without:recovery_code', 'string', 'max:16'],
            'recovery_code' => ['nullable', 'required_without:code', 'string', 'max:32'],
        ]);

        $resolved = $challenges->resolve($validated['challenge'], function (int $userId) use ($validated, $twoFactor) {
            $user = User::find($userId);
            if ($user === null) {
                return null;
            }

            $method = $twoFactor->verifyForLogin($user, $validated['code'] ?? null, $validated['recovery_code'] ?? null);
            if ($method === null) {
                $this->authLogger->twoFactorFailed($user->id);

                return null;
            }

            return $user;
        });

        $user = $resolved['result'];
        $this->authLogger->loginSuccess($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, $resolved['device_name']);
    }

    public function register(Request $request): JsonResponse
    {
        // Doğrulamadan önce: kapalıyken adresin kayıtlı olup olmadığı da sızmaz.
        abort_unless(config('accounts.registration_enabled'), 403, 'Yeni hesap açma bu sunucuda kapalı.');

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $this->authLogger->registered($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, 'api-token', 201);
    }

    /** Yeni hesap açmanın bu sunucuda açık olup olmadığı. */
    public function registrationStatus(): JsonResponse
    {
        return response()->json(['data' => [
            'enabled' => (bool) config('accounts.registration_enabled'),
        ]]);
    }

    /** Demo modunun açık olup olmadığı ve demo hesaplarının ömrü (saat). */
    public function demoStatus(): JsonResponse
    {
        return response()->json(['data' => [
            'enabled' => (bool) config('demo.enabled'),
            'ttl_hours' => (int) config('demo.ttl_hours'),
        ]]);
    }

    /**
     * Ziyaretçiye örnek verili geçici bir demo hesabı açar ve oturum başlatır.
     * Demo modu kapalıysa 404, kapasite doluysa 503 döner.
     */
    public function startDemo(Request $request, StartDemoSession $start): JsonResponse
    {
        $validated = $request->validate(['locale' => ['sometimes', 'in:tr,en']]);

        $user = $start->handle($request->ip(), $validated['locale'] ?? 'tr');
        $this->authLogger->loginSuccess($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, 'demo', 201);
    }

    public function logout(Request $request, DemoData $demo): JsonResponse
    {
        $user = $request->user();
        // Bearer isteğinde gerçek token silinir; SPA oturumunda token yoktur.
        if ($request->bearerToken() !== null) {
            $user->currentAccessToken()->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $this->authLogger->logout($user->id);

        // Demo hesabı çıkışta beklemeden silinir; yeri başka ziyaretçiye açılır.
        if ($user->is_demo) {
            $demo->purge($user, deleteUser: true);
        }

        return response()->json(['message' => 'Çıkış yapıldı.']);
    }

    private function authenticatedResponse(Request $request, User $user, string $tokenName, int $status = 200): JsonResponse
    {
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return response()->json([
                'data' => new UserResource($user),
            ], $status);
        }

        return response()->json([
            'data' => [
                'token' => $user->createToken($tokenName)->plainTextToken,
                'token_type' => 'Bearer',
                'user' => new UserResource($user),
            ],
        ], $status);
    }
}
