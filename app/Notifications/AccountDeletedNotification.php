<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Hesap silindikten sonra eski adrese giden son ileti. Hesap artık
 * olmadığından adrese doğrudan gönderilir; kuyrukta kullanıcı modeli değil
 * yalnızca ad taşınır.
 */
class AccountDeletedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Hesabınız silindi')
            ->greeting('Merhaba '.$this->name.',')
            ->line('FinanceMaster hesabınız ve ona bağlı bütün veriler (hesaplar, işlemler, bütçeler, hedefler, bildirimler, denetim kaydı) kalıcı olarak silindi.')
            ->line('Bu işlem geri alınamaz. Uygulamayı yeniden kullanmak isterseniz yeni bir hesap açabilirsiniz.');
    }
}
