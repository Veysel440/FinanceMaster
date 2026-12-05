<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Mevcut adrese gider: hesabın e-postasını değiştirme isteği yapıldı. */
class EmailChangeRequestedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $newEmail) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('E-posta değişikliği istendi')
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line('Hesabınızın e-posta adresini '.$this->newEmail.' olarak değiştirme isteği yapıldı.')
            ->line('Değişiklik, yeni adrese gönderilen bağlantı açılana kadar uygulanmaz.')
            ->action('İsteği gözden geçir', rtrim((string) config('app.frontend_url'), '/').'/profile')
            ->line('Bu isteği siz yapmadıysanız profil sayfasından iptal edin ve şifrenizi hemen değiştirin.');
    }
}
