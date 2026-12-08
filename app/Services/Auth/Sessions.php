<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Bir kullanıcının açık oturumlarını kapatır: API belirteçleri ve (oturum
 * sürücüsü veritabanıysa) SPA oturumları. İsteği yapan cihaz istenirse
 * korunur.
 */
final class Sessions
{
    public function endAll(User $user, ?int $keepTokenId = null, ?string $keepSessionId = null): void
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
