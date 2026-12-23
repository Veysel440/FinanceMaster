<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Bir kullanıcının açık oturumlarını kapatır: API belirteçleri ve (oturum
 * sürücüsü veritabanıysa) tarayıcı oturumları.
 *
 * Kural, web ve API için aynıdır (ADR 0049):
 * - Şifre değişikliği, iki adımlı doğrulamanın açılması ve kapatılması: öteki
 *   cihazlar kapanır, değişikliği yapan cihaz açık kalır (endOthers).
 * - Şifre sıfırlama, e-posta adresinin değişmesi ve art arda yanlış şifre:
 *   isteğin sahibi kesin değildir, bu cihaz dahil hepsi kapanır (endAll).
 */
final class Sessions
{
    public function endOthers(User $user): void
    {
        $request = request();
        $session = $request->hasSession() ? $request->session() : null;
        $session?->regenerate(); // Ele geçirilmiş oturum kimliği de geçersiz kalsın.
        // Çerez oturumunda geçici belirteç döner; yalnızca gerçek API belirteci korunur.
        $token = $request->user()?->currentAccessToken();

        $this->end($user, $token instanceof PersonalAccessToken ? (int) $token->getKey() : null, $session?->getId());
    }

    public function endAll(User $user): void
    {
        $this->end($user, null, null);
    }

    private function end(User $user, ?int $keepTokenId, ?string $keepSessionId): void
    {
        $user->tokens()
            ->when($keepTokenId !== null, fn ($q) => $q->whereKeyNot($keepTokenId))
            ->delete();

        if (config('session.driver') === 'database') {
            DB::table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->when($keepSessionId !== null, fn ($q) => $q->where('id', '!=', $keepSessionId))
                ->delete();
        }
    }
}
