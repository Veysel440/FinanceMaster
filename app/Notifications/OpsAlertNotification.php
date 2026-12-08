<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yöneticiye giden işletim uyarısı (zamanlanmış görev, kuyruk işi, yedek).
 *
 * Bilerek kuyruğa alınmaz: sorun çoğunlukla kuyruğun kendisindedir.
 * İçinde kullanıcı verisi yoktur; yalnızca görev adı ve hata türü.
 */
class OpsAlertNotification extends Notification
{
    /** @param  list<string>  $lines */
    public function __construct(public readonly string $subject, public readonly array $lines) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->error()
            ->subject('['.config('app.name').'] '.$this->subject)
            ->line(now()->format('d.m.Y H:i').' itibarıyla:');

        foreach ($this->lines as $line) {
            $mail->line($line);
        }

        return $mail->line('Ayrıntı error_log günlüğündedir. Aynı konuda bir saat içinde yeni uyarı gönderilmez.');
    }
}
