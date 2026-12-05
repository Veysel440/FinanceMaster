<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Parola sıfırlama bağlantısı. Belirteç veritabanında yalnızca özet olarak
 * durur (Laravel parola aracısı); düz hâli yalnızca bu e-postada bulunur.
 */
class ResetPasswordNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] public readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function url(string $email): string
    {
        return rtrim((string) config('app.frontend_url'), '/').'/sifre-yenile?'.http_build_query([
            'token' => $this->token,
            'email' => $email,
        ], '', '&', PHP_QUERY_RFC3986);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('Şifre sıfırlama isteği')
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line('FinanceMaster hesabınız için şifre sıfırlama isteği aldık.')
            ->action('Yeni şifre belirle', $this->url($notifiable->email))
            ->line("Bağlantı {$minutes} dakika geçerlidir ve yalnızca bir kez kullanılabilir.")
            ->line('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; şifreniz değişmez.');
    }
}
