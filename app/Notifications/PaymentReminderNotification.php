<?php

namespace App\Notifications;

use App\Services\Planning\PaymentReminders;
use Carbon\CarbonImmutable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Yaklaşan ödemelerin günlük özeti (ADR 0024). Kuyruğa atılmaz: işin
 * (SendPaymentReminders) içinde gönderilir, hata verirse iş hakları geri
 * bırakıp yeniden denenir.
 */
class PaymentReminderNotification extends Notification
{
    /**
     * @param  list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}>  $items
     */
    public function __construct(public readonly array $items, public readonly string $today) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $count = count($this->items);
        $cancels = $this->cancels();

        return [
            'title' => $cancels === $count ? 'İptal günü yaklaşıyor' : 'Yaklaşan ödemeler',
            // Bildirim sayfası gizlilik modunda da açıktır: kişi adı yalnızca e-postada yazılır.
            'body' => $count === 1 ? $this->line($this->items[0], hidePerson: true) : ($cancels > 0 ? "{$count} hatırlatman var. İlki: " : "{$count} ödemen yaklaşıyor. İlki: ").$this->line($this->items[0], hidePerson: true),
            'url' => '/calendar',
            'items' => array_map(fn (array $i) => [
                'kind' => $i['kind'],
                'ref_id' => $i['ref_id'],
                'due_on' => $i['due_on'],
                'amount_minor' => $i['amount_minor'],
                'currency' => $i['currency'],
                'estimated' => $i['estimated'],
            ], $this->items),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $count = count($this->items);
        $cancels = $this->cancels();
        $mail = (new MailMessage)
            ->subject($count === 1 ? ($cancels === 1 ? 'İptal için son gün: ' : 'Yaklaşan ödeme: ').$this->items[0]['title'] : ($cancels === $count ? 'İptal günü yaklaşanlar (' : 'Yaklaşan ödemeler (').$count.')')
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line(match (true) {
                $cancels === $count => 'Vazgeçmek istersen iptal için son günü yaklaşanlar:',
                $cancels > 0 => 'Önümüzdeki günlerdeki ödemelerin ve iptal günlerin:',
                array_diff(array_column($this->items, 'kind'), [PaymentReminders::KIND_RECEIVABLE]) === [] => 'Önümüzdeki günlerde alacakların:',
                default => 'Önümüzdeki günlerde ödenmesi gerekenler:',
            });

        foreach ($this->items as $item) {
            $mail->line('• '.$this->line($item));
        }

        return $mail
            ->action('Takvimi aç', rtrim((string) config('app.frontend_url'), '/').'/calendar')
            ->line('Hatırlatma gününü ya da hatırlatmayı kapatmayı Ayarlar sayfasından değiştirebilirsin.');
    }

    /** @param  array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int, currency: string, estimated: bool}  $item */
    private function line(array $item, bool $hidePerson = false): string
    {
        $what = match ($item['kind']) {
            PaymentReminders::KIND_CARD => $item['title'].' ekstresi',
            PaymentReminders::KIND_DEBT => $hidePerson ? 'Elden borcun' : $item['title'].' (geri ödeyeceğin borç)',
            PaymentReminders::KIND_RECEIVABLE => $hidePerson ? 'Elden alacağın' : $item['title'].' (senin alacağın)',
            default => $item['title'],
        };
        $amount = number_format($item['amount_minor'] / 100, 2, ',', '.').' '.$item['currency'].($item['estimated'] ? ' (tahmini)' : '');

        return $item['kind'] === PaymentReminders::KIND_CANCEL
            ? sprintf('%s: iptal için son gün %s; iptal etmezsen %s ödenecek', $what, $this->when($item['due_on']), $amount)
            : sprintf('%s: %s, %s', $what, $amount, $this->when($item['due_on']));
    }

    private function cancels(): int
    {
        return count(array_keys(array_column($this->items, 'kind'), PaymentReminders::KIND_CANCEL, true));
    }

    private function when(string $date): string
    {
        $days = (int) CarbonImmutable::parse($this->today)->diffInDays(CarbonImmutable::parse($date));

        return match ($days) {
            0 => 'bugün',
            1 => 'yarın',
            default => CarbonImmutable::parse($date)->format('d.m.Y').' ('.$days.' gün sonra)',
        };
    }
}
