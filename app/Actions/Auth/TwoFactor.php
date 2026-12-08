<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
use App\Services\Auth\Sessions;
use App\Services\Auth\Totp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * İki adımlı doğrulama (TOTP) yaşam döngüsü:
 *
 * 1. begin(): yeni gizli anahtar üretilir ama henüz etkin değildir.
 * 2. confirm(): kullanıcı uygulamadaki kodu girince etkinleşir ve 8 kurtarma
 *    kodu bir kez gösterilir. Kodların yalnızca SHA-256 özeti saklanır.
 * 3. Girişte verifyForLogin(): doğrulayıcı kodu ya da kurtarma kodu.
 * 4. disable() / regenerateRecoveryCodes().
 *
 * Her doğrulama kullanıcı satırını kilitler: aynı TOTP kodu (aynı zaman
 * adımı) ve aynı kurtarma kodu ikinci kez kabul edilmez, eşzamanlı iki
 * istekte bile.
 */
class TwoFactor
{
    public const RECOVERY_CODE_COUNT = 8;

    public function __construct(private Totp $totp, private AuditLogger $audit, private Sessions $sessions) {}

    /** @return array{secret: string, otpauth_url: string} */
    public function begin(User $user): array
    {
        if ($user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['two_factor' => 'İki adımlı doğrulama zaten açık.']);
        }

        $secret = $this->totp->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_last_step' => null,
        ])->save();

        return [
            'secret' => $secret,
            'otpauth_url' => $this->totp->uri((string) config('app.name', 'FinanceMaster'), $user->email, $secret),
        ];
    }

    /**
     * Açılınca istekte bulunan cihaz dışındaki bütün oturumlar kapanır: şifreyi
     * önceden ele geçirmiş biri açık oturumuyla içeride kalmasın.
     *
     * @return list<string> Düz kurtarma kodları; yalnızca bu yanıtta görünür.
     */
    public function confirm(User $user, string $code, ?int $keepTokenId = null, ?string $keepSessionId = null): array
    {
        $codes = DB::transaction(function () use ($user, $code, $keepTokenId, $keepSessionId) {
            $locked = $this->lock($user);

            if ($locked->hasTwoFactorEnabled()) {
                throw ValidationException::withMessages(['code' => 'İki adımlı doğrulama zaten açık.']);
            }
            if ($locked->two_factor_secret === null) {
                throw ValidationException::withMessages(['code' => 'Önce kurulumu başlatın.']);
            }

            $step = $this->totp->verify($locked->two_factor_secret, $code);
            if ($step === null) {
                throw ValidationException::withMessages(['code' => 'Kod hatalı. Uygulamadaki güncel kodu girin.']);
            }

            [$plain, $hashes] = $this->makeRecoveryCodes();
            $locked->forceFill([
                'two_factor_confirmed_at' => now(),
                'two_factor_last_step' => $step,
                'two_factor_recovery_codes' => $hashes,
            ])->save();

            $this->sessions->endAll($locked, $keepTokenId, $keepSessionId);
            $this->audit->account($locked, 'user.two_factor_enabled');

            return $plain;
        });

        $user->refresh();
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::TWO_FACTOR_ENABLED));

        return $codes;
    }

    /** Kapatmak için geçerli bir doğrulayıcı kodu ya da kurtarma kodu gerekir. */
    public function disable(User $user, string $code): void
    {
        DB::transaction(function () use ($user, $code) {
            $locked = $this->lock($user);

            if (! $locked->hasTwoFactorEnabled()) {
                throw ValidationException::withMessages(['code' => 'İki adımlı doğrulama zaten kapalı.']);
            }
            if ($this->consume($locked, $code, $code) === null) {
                throw ValidationException::withMessages(['code' => 'Kod hatalı.']);
            }

            $locked->forceFill([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_last_step' => null,
            ])->save();

            $this->audit->account($locked, 'user.two_factor_disabled');
        });

        $user->refresh();
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::TWO_FACTOR_DISABLED));
    }

    /** @return list<string> */
    public function regenerateRecoveryCodes(User $user): array
    {
        $codes = DB::transaction(function () use ($user) {
            $locked = $this->lock($user);

            if (! $locked->hasTwoFactorEnabled()) {
                throw ValidationException::withMessages(['two_factor' => 'İki adımlı doğrulama kapalı.']);
            }

            [$plain, $hashes] = $this->makeRecoveryCodes();
            $locked->forceFill(['two_factor_recovery_codes' => $hashes])->save();
            $this->audit->account($locked, 'user.recovery_codes_regenerated');

            return $plain;
        });

        $user->refresh();
        $user->notify(new AccountSecurityNotification(AccountSecurityNotification::RECOVERY_CODES_REGENERATED));

        return $codes;
    }

    /**
     * Girişin ikinci adımı. Başarılıysa 'totp' ya da 'recovery', değilse null.
     * Kurtarma kodu kullanılınca silinir ve kullanıcı e-postayla uyarılır.
     */
    public function verifyForLogin(User $user, ?string $code, ?string $recoveryCode): ?string
    {
        $method = DB::transaction(function () use ($user, $code, $recoveryCode) {
            $locked = $this->lock($user);
            if (! $locked->hasTwoFactorEnabled()) {
                return null;
            }

            $method = $this->consume($locked, $code, $recoveryCode);
            if ($method === 'recovery') {
                $this->audit->account($locked, 'user.recovery_code_used', [
                    'remaining' => count($locked->two_factor_recovery_codes ?? []),
                ]);
            }

            return $method;
        });

        $user->refresh();
        if ($method === 'recovery') {
            $user->notify(new AccountSecurityNotification(AccountSecurityNotification::RECOVERY_CODE_USED));
        }

        return $method;
    }

    /** Kilitli satır üzerinde kodu doğrular ve tüketir. */
    private function consume(User $locked, ?string $code, ?string $recoveryCode): ?string
    {
        $secret = (string) $locked->two_factor_secret;

        if ($code !== null && $code !== '') {
            $step = $this->totp->verify($secret, $code, $locked->two_factor_last_step);
            if ($step !== null) {
                $locked->forceFill(['two_factor_last_step' => $step])->save();

                return 'totp';
            }
        }

        if ($recoveryCode !== null && $recoveryCode !== '') {
            $hash = $this->hashRecoveryCode($recoveryCode);
            $hashes = $locked->two_factor_recovery_codes ?? [];
            $match = null;
            foreach ($hashes as $index => $candidate) {
                if (hash_equals($candidate, $hash)) {
                    $match = $index;
                }
            }

            if ($match !== null) {
                unset($hashes[$match]);
                $locked->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return 'recovery';
            }
        }

        return null;
    }

    private function lock(User $user): User
    {
        return User::whereKey($user->id)->lockForUpdate()->firstOrFail();
    }

    /** @return array{0: list<string>, 1: list<string>} [düz kodlar, özetler] */
    private function makeRecoveryCodes(): array
    {
        $plain = [];
        for ($i = 0; $i < self::RECOVERY_CODE_COUNT; $i++) {
            // 10 karakter, küçük harf + rakam: ~51 bit; yazması ve okuması kolay.
            $plain[] = Str::lower(Str::random(5)).'-'.Str::lower(Str::random(5));
        }

        return [$plain, array_map(fn (string $c) => $this->hashRecoveryCode($c), $plain)];
    }

    private function hashRecoveryCode(string $code): string
    {
        $normalized = strtolower(preg_replace('/[^a-zA-Z0-9]/', '', $code) ?? '');

        return hash('sha256', $normalized);
    }
}
