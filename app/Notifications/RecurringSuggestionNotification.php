<?php

namespace App\Notifications;

use App\Services\Planning\PaymentReminders;
use Illuminate\Notifications\Notification;

/**
 * Düzenli ödeme ya da gelir bulundu, uygulama içi bildirim (ADR 0027).
 * Kuyruğa atılmaz: seri kaydıyla aynı DB işleminde yazılır.
 */
class RecurringSuggestionNotification extends Notification
{
    /**
     * @param  non-empty-list<array<string, mixed>>  $items  RecurringDetector önerileri
     */
    public function __construct(public readonly array $items) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $items = $this->items;   // RecurringDetector sırası: giderler önce, aylık yüke göre büyükten küçüğe
        $first = $this->line($items[0]);

        return [
            'title' => 'Düzenli işlem bulundu',
            'body' => count($items) === 1
                ? $first.' Tekrarlayan işlem olarak ekleyelim mi?'
                : count($items).' düzenli işlem bulundu. İlki: '.$first.' Tekrarlayan işlem olarak eklemek için önerilere bak.',
            'suggestion_keys' => array_column($items, 'key'),
            'url' => '/recurring#oneriler',
        ];
    }

    /** @param  array<string, mixed>  $item */
    private function line(array $item): string
    {
        $money = number_format($item['amount_minor'] / 100, 2, ',', '.').' '.$item['currency'];
        $amount = ($item['amount_varies'] ? 'yaklaşık ' : '').$money;
        $every = $item['frequency'] === 'weekly' ? 'her hafta' : 'her ay';
        $name = PaymentReminders::title((string) $item['description']);

        return $item['type'] === 'income'
            ? "“{$name}” {$every} {$amount} olarak geliyor."
            : "“{$name}” için {$every} {$amount} ödüyorsun.";
    }
}
