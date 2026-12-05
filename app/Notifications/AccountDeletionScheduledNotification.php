<?php

namespace App\Notifications;

use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Silme isteği alındı: hesap bekleme süresi sonunda silinecek. İsteği
 * kullanıcı yapmadıysa giriş yapıp iptal edebilir.
 */
class AccountDeletionScheduledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly CarbonInterface $scheduledFor) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $when = $this->scheduledFor->copy()->timezone((string) config('app.timezone'))->format('d.m.Y H:i');

        return (new MailMessage)
            ->subject('Hesabınız silinecek')
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line("FinanceMaster hesabınızın silinmesi istendi. Hesabınız ve bütün verileriniz {$when} tarihinde kalıcı olarak silinecek.")
            ->line('O zamana kadar giriş yapıp profil sayfasından isteği iptal edebilir, verilerinizi indirebilirsiniz.')
            ->action('Giriş yap', rtrim((string) config('app.frontend_url'), '/').'/login')
            ->line('Bu isteği siz yapmadıysanız hemen giriş yapıp iptal edin ve şifrenizi değiştirin.');
    }
}
