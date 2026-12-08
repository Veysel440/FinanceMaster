<?php

namespace App\Notifications;

use App\Actions\Users\ChangeEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yeni adrese gider: değişikliği onaylayan tek kullanımlık bağlantı.
 *
 * Alıcı henüz hesabın sahibi olduğunu kanıtlamamış bir adrestir. Bu yüzden
 * e-postada kullanıcının yazdığı hiçbir metin (adı bile) yer almaz: ad
 * alanına "Ödülünüzü almak için kotu.example'a girin" yazıp başkasının
 * adresini hedef gösteren biri, sitemizin e-postasıyla oltalama yapamasın.
 */
class VerifyEmailChangeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/email-dogrula?token='.urlencode($this->token);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('E-posta adresinizi doğrulayın')
            ->greeting('Merhaba,')
            ->line('FinanceMaster hesabınızın e-posta adresini bu adresle değiştirmek istediniz.')
            ->action('Adresi doğrula', $this->url())
            ->line('Bağlantı '.ChangeEmail::TTL_MINUTES.' dakika geçerlidir ve yalnızca bir kez kullanılabilir.')
            ->line('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; adres değişmez.');
    }
}
