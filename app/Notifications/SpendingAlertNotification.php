<?php

namespace App\Notifications;

use App\Services\Planning\PaymentReminders;
use Illuminate\Notifications\Notification;

/**
 * Olağandışı harcama, uygulama içi bildirim (ADR 0026). Kuyruğa atılmaz:
 * uyarı kaydıyla aynı DB işleminde yazılır.
 */
class SpendingAlertNotification extends Notification
{
    /**
     * @param  list<array{transaction_id: int, category: string, amount_minor: int, typical_minor: int, currency: string, date: string}>  $items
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
        $items = $this->items;
        usort($items, fn ($a, $b) => $b['amount_minor'] <=> $a['amount_minor']);
        $first = $this->line($items[0]);

        return [
            'title' => 'Olağandışı harcama',
            'body' => count($items) === 1 ? $first : count($items).' olağandışı harcama. En büyüğü: '.$first,
            'transaction_ids' => array_column($items, 'transaction_id'),
            'url' => '/transactions',
        ];
    }

    /** @param  array{category: string, amount_minor: int, typical_minor: int, currency: string}  $item */
    private function line(array $item): string
    {
        $money = fn (int $minor) => number_format($minor / 100, 2, ',', '.').' '.$item['currency'];
        $category = PaymentReminders::title($item['category']);

        return "“{$category}” kategorisinde {$money($item['amount_minor'])}; bu kategoride genelde {$money($item['typical_minor'])} civarı harcıyorsun.";
    }
}
