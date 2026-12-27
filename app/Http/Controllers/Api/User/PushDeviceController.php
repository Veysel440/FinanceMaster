<?php

namespace App\Http\Controllers\Api\User;

use App\Http\Controllers\Controller;
use App\Models\PushDevice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/** İsteği yapan telefonun anlık bildirim ayarı (ADR 0083). Yalnızca Bearer oturumu içindir. */
class PushDeviceController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            /** Bu sunucu anlık bildirim gönderiyor mu; false ise seçenek gösterilmez. */
            'available' => (bool) config('push.enabled') && ! $request->user()->is_demo,
            /** Bu telefon kayıtlı mı? */
            'enabled' => PushDevice::where('personal_access_token_id', $this->session($request))->exists(),
        ]]);
    }

    /** Telefonu kaydeder; adresi değişmişse yeniler. Tekrarı zararsızdır. */
    public function update(Request $request): JsonResponse
    {
        abort_unless((bool) config('push.enabled'), 403, __('Anlık bildirim bu sunucuda kapalı.'));

        $validated = $request->validate([
            /** Expo'nun telefona verdiği adres. */
            'token' => ['required', 'string', 'max:255', 'regex:/^Expo(nent)?PushToken\[[\w-]+\]$/D'],
            'platform' => ['required', 'in:ios,android'],
        ]);
        $session = $this->session($request);

        DB::transaction(function () use ($request, $session, $validated) {
            // Aynı telefona başka bir hesapla girilmiş olabilir: adres son oturuma geçer.
            PushDevice::where('token', $validated['token'])->orWhere('personal_access_token_id', $session)->delete();
            PushDevice::create(['user_id' => $request->user()->id, 'personal_access_token_id' => $session, ...$validated]);
        }, 3);

        return response()->json(['data' => ['available' => true, 'enabled' => true]]);
    }

    public function destroy(Request $request): JsonResponse
    {
        PushDevice::where('personal_access_token_id', $this->session($request))->delete();

        return response()->json(['data' => ['available' => (bool) config('push.enabled'), 'enabled' => false]]);
    }

    private function session(Request $request): int
    {
        $token = $request->user()?->currentAccessToken();
        // Tarayıcı oturumunun kalıcı belirteci yoktur.
        abort_unless($token instanceof PersonalAccessToken, 403, __('Anlık bildirim yalnızca mobil uygulamada açılır.'));

        return (int) $token->getKey();
    }
}
