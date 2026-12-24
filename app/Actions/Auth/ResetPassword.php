<?php

namespace App\Actions\Auth;

use App\Models\User;
use App\Notifications\AccountSecurityNotification;
use App\Services\AuditLogger;
use App\Services\Auth\AccountLockout;
use App\Services\Auth\Sessions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * "Şifremi unuttum" akışı, Laravel'in parola aracısı üzerine kuruludur:
 *
 * - Belirteç veritabanında yalnızca bcrypt özeti olarak durur, 60 dakika
 *   geçerlidir ve kullanılınca silinir. Aynı hesap için 60 saniyede bir
 *   bağlantıdan fazlası gönderilmez.
 * - Yanıt, adresin kayıtlı olup olmadığını söylemez.
 * - Sıfırlama bütün oturumları ve API belirteçlerini kapatır, "beni hatırla"
 *   belirtecini yeniler ve kullanıcıya bilgi e-postası gönderir.
 * - İki adımlı doğrulama açıksa kapanmaz: e-postayı ele geçiren kişi yine de
 *   doğrulayıcı kod olmadan giremez.
 * - Demo hesaplarına bağlantı gönderilmez, onların şifresi sıfırlanamaz.
 */
class ResetPassword
{
    public function __construct(private AuditLogger $audit, private AccountLockout $lockout, private Sessions $sessions) {}

    /** Hesap yoksa, demo hesabıysa ya da kısa süre önce bağlantı gönderildiyse sessizce hiçbir şey yapmaz. */
    public function sendLink(string $email): void
    {
        $user = User::where('email', $email)->first();
        if ($user === null || $user->is_demo) {
            return;
        }

        Password::broker()->sendResetLink(['email' => $user->email]);
    }

    /** @throws ValidationException Belirteç geçersiz, süresi dolmuş ya da hesap bulunamazsa. */
    public function reset(string $email, #[\SensitiveParameter] string $token, #[\SensitiveParameter] string $password): User
    {
        $target = User::where('email', $email)->first();
        if ($target === null || $target->is_demo) {
            throw $this->invalid();
        }

        $status = Password::broker()->reset(
            ['email' => $target->email, 'token' => $token, 'password' => $password],
            function (User $user, string $password) {
                DB::transaction(function () use ($user, $password) {
                    $user->forceFill(['password' => $password]);
                    $user->setRememberToken(Str::random(60));
                    $user->save();

                    // Şifreyi bilen herkes dışarıda kalsın: bütün cihazlardaki oturumlar kapanır.
                    $this->sessions->endAll($user);

                    $this->audit->account($user, 'user.password_reset');
                });
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw $this->invalid();
        }

        // Adresine erişimini kanıtlayan sahip, başkasının yanlış denemeleriyle
        // dolan hesap kilidinde beklemesin.
        $this->lockout->clearLogin($target->email);
        $target->notify(new AccountSecurityNotification(AccountSecurityNotification::PASSWORD_RESET));

        return $target;
    }

    private function invalid(): ValidationException
    {
        // Kayıtlı olmayan adres ile hatalı belirteç aynı yanıtı alır.
        return ValidationException::withMessages([
            'token' => __('Bağlantı geçersiz ya da süresi dolmuş. Yeniden şifre sıfırlama isteyin.'),
        ]);
    }
}
