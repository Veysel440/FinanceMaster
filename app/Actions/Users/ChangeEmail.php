<?php

namespace App\Actions\Users;

use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\EmailChangedNotification;
use App\Notifications\EmailChangeRequestedNotification;
use App\Notifications\VerifyEmailChangeNotification;
use App\Services\Auth\Sessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * E-posta değişikliği iki adımlıdır; adres, bağlantı yeni adreste açılana
 * kadar değişmez:
 *
 * 1. request(): yeni adres beklemeye alınır, yeni adrese tek kullanımlık ve
 *    süreli bir doğrulama bağlantısı, eski adrese "değişiklik istendi" uyarısı
 *    gider. Belirteç yalnızca özet (SHA-256) olarak saklanır.
 * 2. confirm(): belirteç geçerliyse ve adres hâlâ boştaysa değişiklik
 *    uygulanır, belirteç silinir, API belirteçleri iptal edilir ve eski
 *    adrese "adresiniz değişti" bildirimi gider.
 *
 * Kullanıcı bekleyen değişikliği cancel() ile iptal edebilir.
 */
class ChangeEmail
{
    /** Bağlantının geçerlilik süresi (dakika). */
    public const TTL_MINUTES = 60;

    /** Bir adrese 24 saatte gidebilecek doğrulama bağlantısı. */
    public const LINKS_PER_ADDRESS = 3;

    public function __construct(private Sessions $sessions) {}

    /**
     * @throws ValidationException Bu adrese 24 saatte çok sayıda bağlantı gittiyse.
     */
    public function request(User $user, string $newEmail): void
    {
        // Kullanıcı başına sınırlar başkasının adresine bağlantı yağdırmayı
        // durdurmaz (çok sayıda hesap açılabilir): hedef adres başına da sınır.
        // Hak gönderimden önce atomik olarak ayrılır.
        $key = 'email-change-to:'.hash('sha256', mb_strtolower(trim($newEmail)));
        if (RateLimiter::increment($key, 86400) > self::LINKS_PER_ADDRESS) {
            throw ValidationException::withMessages([
                'email' => 'Bu adrese kısa sürede çok sayıda doğrulama bağlantısı gönderildi. Daha sonra yeniden deneyin.',
            ]);
        }

        $token = Str::random(64);

        DB::transaction(function () use ($user, $newEmail, $token) {
            $user->forceFill([
                'pending_email' => $newEmail,
                'email_change_token' => hash('sha256', $token),
                'email_change_expires_at' => now()->addMinutes(self::TTL_MINUTES),
            ])->save();

            $this->audit($user, 'user.email_change_requested', null, ['pending_email' => $newEmail]);
        });

        Notification::route('mail', $newEmail)->notify(new VerifyEmailChangeNotification($token));
        $user->notify(new EmailChangeRequestedNotification($newEmail));
    }

    public function cancel(User $user): void
    {
        if ($user->pending_email === null) {
            return;
        }

        DB::transaction(function () use ($user) {
            $pending = $user->pending_email;
            $this->clear($user);
            $this->audit($user, 'user.email_change_cancelled', ['pending_email' => $pending], null);
        });
    }

    /** @throws ValidationException Belirteç geçersiz, süresi dolmuş ya da adres alınmışsa. */
    public function confirm(string $token): User
    {
        $hash = hash('sha256', $token);

        // Hata durumunda bekleyen değişiklik silinir; bu silme geri alınmasın diye
        // hata, işlem (transaction) kapandıktan sonra fırlatılır.
        [$user, $oldEmail, $error] = DB::transaction(function () use ($hash) {
            $user = User::where('email_change_token', $hash)->lockForUpdate()->first();

            if ($user === null || $user->pending_email === null) {
                return [null, null, 'Bağlantı geçersiz ya da daha önce kullanılmış.'];
            }

            if ($user->email_change_expires_at === null || $user->email_change_expires_at->isPast()) {
                $this->clear($user);

                return [null, null, 'Bağlantının süresi dolmuş. Değişikliği yeniden isteyin.'];
            }

            $newEmail = $user->pending_email;
            // İstekten bu yana adres başka bir hesaba geçmiş olabilir.
            if (User::where('email', $newEmail)->whereKeyNot($user->id)->lockForUpdate()->exists()) {
                $this->clear($user);

                return [null, null, 'Bu e-posta adresi artık başka bir hesapta kullanılıyor.'];
            }

            $oldEmail = $user->email;
            $user->forceFill([
                'email' => $newEmail,
                'email_verified_at' => now(),
                'pending_email' => null,
                'email_change_token' => null,
                'email_change_expires_at' => null,
            ])->save();

            // Adres hesabın kurtarma kanalıdır: açık oturumların hepsi kapanır. API
            // belirteçleri silinir; parola değişmediği için Sanctum'un parola özeti
            // denetimi tarayıcı oturumlarını kapatmaz, onlar da burada silinir.
            $user->setRememberToken(Str::random(60));
            $user->save();
            $this->sessions->endAll($user);

            $this->audit($user, 'user.email_changed', ['email' => $oldEmail], ['email' => $newEmail]);

            return [$user, $oldEmail, null];
        });

        if ($error !== null || $user === null || $oldEmail === null) {
            throw ValidationException::withMessages(['token' => $error ?? 'Bağlantı geçersiz.']);
        }

        Notification::route('mail', $oldEmail)->notify(new EmailChangedNotification($user->email, $user->name));

        return $user;
    }

    private function clear(User $user): void
    {
        $user->forceFill([
            'pending_email' => null,
            'email_change_token' => null,
            'email_change_expires_at' => null,
        ])->save();
    }

    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    private function audit(User $user, string $action, ?array $before, ?array $after): void
    {
        AuditLog::create([
            'user_id' => $user->id,
            'action' => $action,
            'subject_type' => 'user',
            'subject_id' => $user->id,
            'before' => $before,
            'after' => $after,
            'request_id' => app()->bound('request_id') ? app('request_id') : null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }
}
