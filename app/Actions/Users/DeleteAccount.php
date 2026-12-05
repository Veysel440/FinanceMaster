<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Notifications\AccountDeletedNotification;
use App\Notifications\AccountDeletionScheduledNotification;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
use App\Services\Users\AccountEraser;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Hesap silme (KVKK md. 7, GDPR md. 17: silme hakkı), bekleme süreli:
 *
 * 1. request(): hesap `accounts.deletion_grace_days` gün sonra silinmek üzere
 *    işaretlenir, kullanıcıya e-posta gider. Süre 0 ise hemen silinir.
 * 2. cancel(): süre dolmadan istek geri alınır.
 * 3. eraseIfDue(): zamanlanmış komut, süresi dolan hesabı siler. Satır
 *    kilitlenip koşul yeniden denetlenir; aynı anda yapılan iptal kazanır.
 *
 * Silme kalıcıdır: hesap, bütün finansal veriler, bildirimler, oturumlar,
 * belirteçler, denetim kaydı ve profil fotoğrafı. Veritabanı dışında kalanlar
 * yalnızca süreyle dönen günlük dosyalarıdır (kimlik 30, API 14, finans 90
 * gün); ayrıntı ve gerekçe ADR 0015'tedir.
 */
class DeleteAccount
{
    public function __construct(
        private AccountEraser $eraser,
        private AuditLogger $audit,
    ) {}

    /** @return CarbonInterface|null Silineceği an; hemen silindiyse null. */
    public function request(User $user): ?CarbonInterface
    {
        $days = (int) config('accounts.deletion_grace_days');
        if ($days <= 0) {
            $this->erase($user, 'immediate');

            return null;
        }

        [$at, $isNew] = DB::transaction(function () use ($user, $days) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();

            // Tekrar istek süreyi uzatmaz ve ikinci e-posta göndermez.
            if ($locked->deletion_scheduled_at !== null) {
                return [$locked->deletion_scheduled_at, false];
            }

            $at = now()->addDays($days)->startOfMinute();
            $locked->forceFill(['deletion_scheduled_at' => $at])->save();
            $this->audit->account($locked, 'user.deletion_scheduled', ['scheduled_for' => $at->toIso8601String()]);

            return [$at, true];
        });

        $user->refresh();
        if ($isNew) {
            $user->notify(new AccountDeletionScheduledNotification($at));
        }

        return $at;
    }

    /** @return bool Bekleyen bir istek iptal edildiyse true. */
    public function cancel(User $user): bool
    {
        $cancelled = DB::transaction(function () use ($user) {
            $locked = User::whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($locked->deletion_scheduled_at === null) {
                return false;
            }

            $locked->forceFill(['deletion_scheduled_at' => null])->save();
            $this->audit->account($locked, 'user.deletion_cancelled');

            return true;
        });

        $user->refresh();
        if ($cancelled) {
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::DELETION_CANCELLED));
        }

        return $cancelled;
    }

    /** Süresi dolmuşsa ve bu arada iptal edilmediyse siler. */
    public function eraseIfDue(User $user): bool
    {
        return $this->erase($user, 'scheduled', fn (User $locked) => ! $locked->is_demo
            && $locked->deletion_scheduled_at !== null
            && $locked->deletion_scheduled_at->lte(now()));
    }

    /** @param  (\Closure(User): bool)|null  $guard */
    private function erase(User $user, string $reason, ?\Closure $guard = null): bool
    {
        $userId = $user->id;
        $email = $user->email;
        $name = $user->name;
        $isDemo = (bool) $user->is_demo;

        if (! $this->eraser->erase($user, $guard)) {
            return false;
        }

        // Kimlik doğrulama günlüğüne yalnızca numara yazılır; silinen kişinin adresi saklanmaz.
        Log::channel('auth_log')->info('AUTH_ACCOUNT_DELETED', [
            'user_id' => $userId,
            'reason' => $reason,
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
        ]);

        if (! $isDemo) {
            Notification::route('mail', $email)->notify(new AccountDeletedNotification($name));
        }

        return true;
    }
}
