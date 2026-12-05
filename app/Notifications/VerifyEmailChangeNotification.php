<?php

namespace App\Notifications;

use App\Actions\Users\ChangeEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Yeni adrese gider: değişikliği onaylayan tek kullanımlık bağlantı. */
class VerifyEmailChangeNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $token, public readonly string $name) {}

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
            ->greeting('Merhaba '.$this->name.',')
            ->line('FinanceMaster hesabınızın e-posta adresini bu adresle değiştirmek istediniz.')
            ->action('Adresi doğrula', $this->url())
            ->line('Bağlantı '.ChangeEmail::TTL_MINUTES.' dakika geçerlidir ve yalnızca bir kez kullanılabilir.')
            ->line('Bu isteği siz yapmadıysanız bu e-postayı yok sayın; adres değişmez.');
    }
}
