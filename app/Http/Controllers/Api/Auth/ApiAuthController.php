<?php

namespace App\Http\Controllers\Api\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\User\UserResource;
use App\Models\User;
use App\Services\AuthLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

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

    public function login(Request $request): JsonResponse
    {
        $credentials = $request->validate([
            'email'       => ['required', 'email'],
            'password'    => ['required', 'string'],
            'device_name' => ['nullable', 'string', 'max:255'],
        ]);

        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            $this->authLogger->loginFailed($credentials['email']);

            throw ValidationException::withMessages([
                'email' => 'E-posta veya şifre hatalı.',
            ]);
        }

        $this->authLogger->loginSuccess($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, $credentials['device_name'] ?? 'api-token');
    }

    public function register(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name'     => ['required', 'string', 'max:255'],
            'email'    => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ]);

        $user = User::create([
            'name'     => $validated['name'],
            'email'    => $validated['email'],
            'password' => Hash::make($validated['password']),
        ]);

        $this->authLogger->registered($user->id, $user->email);

        return $this->authenticatedResponse($request, $user, 'api-token', 201);
    }

    public function logout(Request $request): JsonResponse
    {
        $user  = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $this->authLogger->logout($user->id);

        return response()->json(['message' => 'Logged out']);
    }

    private function authenticatedResponse(Request $request, User $user, string $tokenName, int $status = 200): JsonResponse
    {
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();

            return response()->json([
                'success' => true,
                'data'    => new UserResource($user),
            ], $status);
        }

        return response()->json([
            'token'      => $user->createToken($tokenName)->plainTextToken,
            'token_type' => 'Bearer',
            'user'       => [
                'id'    => $user->id,
                'name'  => $user->name,
                'email' => $user->email,
            ],
        ], $status);
    }
}
