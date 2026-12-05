<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Eski adrese gider: değişiklik uygulandı. */
class EmailChangedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $newEmail, public readonly string $name) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('E-posta adresiniz değişti')
            ->greeting('Merhaba '.$this->name.',')
            ->line('FinanceMaster hesabınızın e-posta adresi '.$this->newEmail.' olarak değiştirildi.')
            ->line('Bu değişikliği siz yapmadıysanız hemen bizimle iletişime geçin.');
    }
}
