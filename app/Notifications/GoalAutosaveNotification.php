<?php

namespace App\Notifications;

use App\Models\GoalAutosave;
use App\Services\Planning\PaymentReminders;
use Illuminate\Notifications\Notification;

/**
 * Otomatik birikimin sonucu, uygulama içi bildirim. Kuyruğa atılmaz: iş
 * aynı DB işleminde yazar, birikim yazılmadan bildirim de yazılmaz.
 */
class GoalAutosaveNotification extends Notification
{
    public function __construct(
        public readonly string $status,
        public readonly int $goalId,
        public readonly string $goalTitle,
        public readonly string $amount,
        public readonly string $currency,
        public readonly bool $transferred,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $title = PaymentReminders::title($this->goalTitle);
        $money = number_format((float) $this->amount, 2, ',', '.').' '.$this->currency;

        return [
            'title' => 'Otomatik birikim',
            'body' => match ($this->status) {
                GoalAutosave::SAVED => "“{$title}” hedefine {$money} ayrıldı".($this->transferred ? ' ve birikim hesabına aktarıldı.' : '.'),
                GoalAutosave::INSUFFICIENT => "“{$title}” için {$money} ayrılamadı: kaynak hesabın bakiyesi yetmedi. Gelecek ay yeniden denenecek.",
                GoalAutosave::ACCOUNT_UNAVAILABLE => "“{$title}” otomatik birikimi durduruldu: seçili hesaplardan biri artık kullanılamıyor.",
                default => "“{$title}” hedefine ulaşıldı; otomatik birikim durduruldu.",
            },
            'status' => $this->status,
            'goal_id' => $this->goalId,
            'url' => '/goals',
        ];
    }
}
