<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Hesabın güvenliğini etkileyen bir değişiklik olduğunda kullanıcıya giden
 * bilgilendirme. Değişikliği kullanıcı yapmadıysa hesabının ele geçirildiğini
 * bu e-postadan öğrenir.
 */
class AccountSecurityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const PASSWORD_RESET = 'password_reset';

    public const PASSWORD_CHANGED = 'password_changed';

    public const TWO_FACTOR_ENABLED = 'two_factor_enabled';

    public const TWO_FACTOR_DISABLED = 'two_factor_disabled';

    public const RECOVERY_CODE_USED = 'recovery_code_used';

    public const RECOVERY_CODES_REGENERATED = 'recovery_codes_regenerated';

    public const DATA_EXPORTED = 'data_exported';

    public const DELETION_CANCELLED = 'deletion_cancelled';

    public const FAILED_LOGINS = 'failed_logins';

    public const TWO_FACTOR_LOCKED = 'two_factor_locked';

    public const PASSWORD_GUESSING = 'password_guessing';

    private const TEXT = [
        self::PASSWORD_RESET => ['Şifreniz sıfırlandı', 'Hesabınızın şifresi e-postayla gönderilen bağlantı kullanılarak sıfırlandı. Bütün cihazlardaki oturumlar kapatıldı.'],
        self::PASSWORD_CHANGED => ['Şifreniz değiştirildi', 'Hesabınızın şifresi profil sayfasından değiştirildi.'],
        self::TWO_FACTOR_ENABLED => ['İki adımlı doğrulama açıldı', 'Hesabınızda iki adımlı doğrulama açıldı. Bundan sonra girişte doğrulayıcı uygulamadaki kod da istenecek.'],
        self::TWO_FACTOR_DISABLED => ['İki adımlı doğrulama kapatıldı', 'Hesabınızda iki adımlı doğrulama kapatıldı. Girişte artık yalnızca şifre isteniyor.'],
        self::RECOVERY_CODE_USED => ['Kurtarma kodu kullanıldı', 'Hesabınıza bir kurtarma koduyla giriş yapıldı. Kullanılan kod artık geçersiz.'],
        self::RECOVERY_CODES_REGENERATED => ['Kurtarma kodları yenilendi', 'Hesabınızın kurtarma kodları yenilendi; eski kodlar artık geçersiz.'],
        self::DATA_EXPORTED => ['Verileriniz indirildi', 'Hesabınızdaki bütün veriler (işlemler, hesaplar, bütçeler, hedefler…) bir dosya olarak indirildi.'],
        self::DELETION_CANCELLED => ['Hesap silme iptal edildi', 'Hesabınızın silinmesi iptal edildi; hesabınız ve verileriniz yerinde duruyor.'],
        self::FAILED_LOGINS => ['Hesabınıza giriş denemeleri', 'Son bir saatte hesabınıza yanlış şifreyle çok sayıda giriş denendi. Giriş bir süreliğine yavaşlatıldı; şifreniz değişmedi.'],
        self::TWO_FACTOR_LOCKED => ['İki adımlı doğrulama kilitlendi', 'Şifreniz doğru girildi ama iki adımlı doğrulama kodu art arda yanlış girildi. Girişin ikinci adımı 15 dakika kapatıldı.'],
        self::PASSWORD_GUESSING => ['Bütün oturumlarınız kapatıldı', 'Açık bir oturumda mevcut şifreniz art arda yanlış girildi. Güvenliğiniz için bütün cihazlardaki oturumlar kapatıldı.'],
    ];

    public function __construct(public readonly string $event)
    {
        if (! isset(self::TEXT[$event])) {
            throw new \InvalidArgumentException("Bilinmeyen güvenlik olayı: {$event}");
        }
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        [$subject, $line] = self::TEXT[$this->event];

        return (new MailMessage)
            ->subject($subject)
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line($line)
            ->line('Bu değişikliği siz yapmadıysanız hemen şifrenizi sıfırlayın ve iki adımlı doğrulamayı açın.');
    }
}
