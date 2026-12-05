<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Zamanlanmış yedek alınamadığında yöneticiye giden uyarı.
 *
 * Bilerek kuyruğa alınmaz: yedeğin çoğunlukla başarısız olma nedeni
 * veritabanıdır ve kuyruk da aynı veritabanını kullanır.
 */
class BackupFailedNotification extends Notification
{
    public function __construct(public readonly string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->error()
            ->subject('['.config('app.name').'] Yedek alınamadı')
            ->line('Zamanlanmış yedek '.now()->format('d.m.Y H:i').' itibarıyla alınamadı.')
            ->line('Neden: '.$this->reason)
            ->line('Ayrıntı error_log günlüğündedir. Sorun giderilene kadar yeni yedek alınmaz; son yedekler silinmez.');
    }
}
