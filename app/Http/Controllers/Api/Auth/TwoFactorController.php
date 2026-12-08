<?php

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\TwoFactor;
use App\Http\Controllers\Controller;
use App\Rules\CurrentPassword;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Profilden iki adımlı doğrulamayı yönetir. Kurulumu başlatmak, kapatmak ve
 * kurtarma kodlarını yenilemek mevcut şifreyi ister: açık unutulmuş bir
 * oturumu ele geçiren kişi bu ayarları değiştiremez.
 */
class TwoFactorController extends Controller
{
    public function __construct(private TwoFactor $twoFactor) {}

    /**
     * Kurulumu başlatır: gizli anahtarı ve karekod adresini döndürür. Kod
     * doğrulanana kadar iki adımlı doğrulama etkin değildir.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', new CurrentPassword($request->user())]]);

        $setup = $this->twoFactor->begin($request->user());

        return response()->json(['data' => [
            /** Base32 gizli anahtar (elle girmek için). */
            'secret' => (string) $setup['secret'],
            /** Karekodun içeriği: otpauth://totp/… */
            'otpauth_url' => (string) $setup['otpauth_url'],
        ]]);
    }

    /**
     * Uygulamadaki kodla kurulumu tamamlar. Kurtarma kodları yalnızca bu
     * yanıtta düz metin olarak döner.
     */
    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:16']]);
        // Bearer istekte geçerli belirteç, SPA'da geçerli oturum korunur
        // (SPA oturumunda currentAccessToken() bir TransientToken'dır).
        $codes = $this->twoFactor->confirm(
            $request->user(),
            $validated['code'],
            $request->bearerToken() !== null ? (int) $request->user()->currentAccessToken()->getKey() : null,
            $request->hasSession() ? $request->session()->getId() : null,
        );

        return response()->json([
            'message' => 'İki adımlı doğrulama açıldı.',
            'data' => ['recovery_codes' => $codes],
        ]);
    }

    /** Kapatır: şifre ve geçerli bir doğrulayıcı kodu ya da kurtarma kodu gerekir. */
    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'password' => ['required', 'string', new CurrentPassword($request->user())],
            'code' => ['required', 'string', 'max:32'],
        ]);

        $this->twoFactor->disable($request->user(), $validated['code']);

        return response()->json(['message' => 'İki adımlı doğrulama kapatıldı.']);
    }

    /** Yeni kurtarma kodları üretir; eskilerin hepsi geçersiz olur. */
    public function recoveryCodes(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', new CurrentPassword($request->user())]]);

        return response()->json([
            'message' => 'Kurtarma kodları yenilendi.',
            'data' => ['recovery_codes' => $this->twoFactor->regenerateRecoveryCodes($request->user())],
        ]);
    }
}
