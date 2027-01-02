<?php

namespace App\Notifications;

use App\Models\StockDay;
use App\Services\Planning\Deadlines;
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
    /** Ödeme olmayan türler (ADR 0057, 0087, 0088) ve MTV (ADR 0089): tek kalemde e-posta konusunun başı. */
    private const DEADLINES = [
        PaymentReminders::KIND_CANCEL => 'İptal için son gün: ',
        PaymentReminders::KIND_CIRCLE => 'Gün toplanıyor: ',
        PaymentReminders::KIND_CIRCLE_TURN => 'Sıra sende: ',
        PaymentReminders::KIND_DEPOSIT => 'Vadeli hesabın vadesi: ',
        PaymentReminders::KIND_SALARY => 'Net maaşın değişiyor: ',
        Deadlines::RENT => 'Kira yenilemesi: ',
        PaymentReminders::KIND_RENT_CHANGE => 'Yeni kirayı onayla: ',
        Deadlines::RETURN => 'İade için son gün: ',
        Deadlines::WARRANTY => 'Garantinin son günü: ',
        Deadlines::VEHICLE_TAX => 'MTV için son gün: ',
        Deadlines::INSPECTION => 'Araç muayenesi: ',
        Deadlines::EXHAUST => 'Egzoz ölçümü: ',
        Deadlines::INSURANCE => 'Trafik sigortası bitiyor: ',
        Deadlines::CASCO => 'Kasko bitiyor: ',
        Deadlines::RENT_TAX => 'Beyanname için son gün: ',
        Deadlines::RENT_TAX_SECOND => 'İkinci taksit için son gün: ',
        Deadlines::ZAKAT => 'Yaklaşıyor: ',
        PaymentReminders::KIND_ZAKAT_TODAY => 'Bugün: ',
        StockDay::IPO => 'Talep toplamanın son günü: ',
        StockDay::DIVIDEND => 'Temettü günü: ',
        StockDay::REPORT => 'Bilanço günü: ',
    ];

    /**
     * @param  list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}>  $items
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
        $kinds = array_unique(array_column($this->items, 'kind'));
        $only = count($kinds) === 1 ? $kinds[0] : null;
        $deadlines = $this->deadlines();

        return [
            'title' => match (true) {
                $deadlines < $count => 'Yaklaşan ödemeler',
                $only === PaymentReminders::KIND_CANCEL => 'İptal günü yaklaşıyor',
                $only === PaymentReminders::KIND_CIRCLE => 'Gün toplanıyor',
                $only === PaymentReminders::KIND_CIRCLE_TURN => 'Günde sıra sende',
                $only === PaymentReminders::KIND_DEPOSIT => 'Vadeli hesabın vadesi doluyor',
                $only === PaymentReminders::KIND_SALARY => 'Net maaşın değişiyor',
                $only === Deadlines::RENT => 'Kira yenilemesi yaklaşıyor',
                $only === PaymentReminders::KIND_RENT_CHANGE => 'Yeni kirayı onayla',
                $only === Deadlines::RETURN => 'İade süresi bitiyor',
                $only === Deadlines::WARRANTY => 'Garanti süresi bitiyor',
                $only === Deadlines::VEHICLE_TAX => 'MTV ödemesi yaklaşıyor',
                $only === Deadlines::INSPECTION => 'Araç muayenesi yaklaşıyor',
                $only === Deadlines::EXHAUST => 'Egzoz ölçümü yaklaşıyor',
                $only === Deadlines::INSURANCE => 'Trafik sigortası bitiyor',
                $only === Deadlines::CASCO => 'Kasko bitiyor',
                $only === Deadlines::RENT_TAX => 'Kira beyannamesi yaklaşıyor',
                $only === Deadlines::RENT_TAX_SECOND => 'Kira vergisinin ikinci taksidi yaklaşıyor',
                $only === Deadlines::ZAKAT => 'Zekât günün yaklaşıyor',
                $only === PaymentReminders::KIND_ZAKAT_TODAY => 'Bugün zekât günün',
                $only === StockDay::IPO => 'Halka arzda talep toplama bitiyor',
                $only === StockDay::DIVIDEND => 'Temettü günü yaklaşıyor',
                $only === StockDay::REPORT => 'Bilanço günü yaklaşıyor',
                default => 'Yaklaşan son günler',
            },
            // Bildirim sayfası gizlilik modunda da açıktır: kişi adı yalnızca e-postada yazılır.
            'body' => $count === 1 ? $this->line($this->items[0], hidePerson: true) : ($deadlines > 0 ? "{$count} hatırlatman var. İlki: " : "{$count} ödemen yaklaşıyor. İlki: ").$this->line($this->items[0], hidePerson: true),
            'url' => '/calendar'.$this->firstDay(),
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
        $deadlines = $this->deadlines();
        $cancels = count(array_keys(array_column($this->items, 'kind'), PaymentReminders::KIND_CANCEL, true));
        $mail = (new MailMessage)
            ->subject($count === 1 ? (self::DEADLINES[$this->items[0]['kind']] ?? 'Yaklaşan ödeme: ').$this->items[0]['title'] : match (true) {
                $cancels === $count => 'İptal günü yaklaşanlar (',
                $deadlines === $count => 'Yaklaşan son günler (',
                default => 'Yaklaşan ödemeler (',
            }.$count.')')
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line(match (true) {
                $cancels === $count => 'Vazgeçmek istersen iptal için son günü yaklaşanlar:',
                $deadlines === $count => 'Önümüzdeki günlerde kaçırmak istemeyeceğin son günler:',
                $deadlines > 0 => 'Önümüzdeki günlerdeki ödemelerin ve son günlerin:',
                array_diff(array_column($this->items, 'kind'), [PaymentReminders::KIND_RECEIVABLE]) === [] => 'Önümüzdeki günlerde alacakların:',
                default => 'Önümüzdeki günlerde ödenmesi gerekenler:',
            });

        foreach ($this->items as $item) {
            $mail->line('• '.$this->line($item));
        }

        return $mail
            ->action('Takvimi aç', rtrim((string) config('app.frontend_url'), '/').'/calendar'.$this->firstDay())
            ->line('Hatırlatma gününü ya da hatırlatmayı kapatmayı Ayarlar sayfasından değiştirebilirsin.');
    }

    /** Takvim ilk kalemin gününde açılır: kira ve garanti günü sonraki ayda olabilir. */
    private function firstDay(): string
    {
        $day = $this->items[0]['due_on'];

        return '?ay='.substr($day, 0, 7).'&gun='.$day;
    }

    /** @param  array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}  $item */
    private function line(array $item, bool $hidePerson = false): string
    {
        $when = $this->when($item['due_on']);
        if ($item['amount_minor'] === null) {
            return $item['title'].match ($item['kind']) {
                PaymentReminders::KIND_CIRCLE => ": toplanma günü {$when}",
                PaymentReminders::KIND_CIRCLE_TURN => ": sıra sende, toplanma günü {$when}",
                Deadlines::RENT => ": sözleşme {$when} yenileniyor",
                PaymentReminders::KIND_RENT_CHANGE => ": sözleşme {$when} yenileniyor; yeni tutarı Kira artışı sayfasında onaylayabilirsin",
                Deadlines::RETURN => ": iade süresinin son günü {$when}",
                Deadlines::VEHICLE_TAX => ": MTV taksitinin son günü {$when}",
                Deadlines::INSPECTION => ": muayenenin son günü {$when}",
                Deadlines::EXHAUST => ": egzoz ölçümünün son günü {$when}",
                Deadlines::INSURANCE => ": trafik sigortasının son günü {$when}",
                Deadlines::CASCO => ": kaskonun son günü {$when}",
                Deadlines::RENT_TAX => ": beyannamenin ve ilk taksidin son günü {$when}",
                Deadlines::RENT_TAX_SECOND => ": ikinci taksidin son günü {$when}",
                Deadlines::ZAKAT => ": {$when}; hesabını Zekât sayfasında görebilirsin",
                PaymentReminders::KIND_ZAKAT_TODAY => ": {$when}; yılın zekâtını Zekât sayfasında kesinleştirebilirsin",
                StockDay::IPO => ": talep toplamanın son günü {$when}",
                StockDay::DIVIDEND => ": temettü günü {$when}",
                StockDay::REPORT => ": bilanço günü {$when}",
                default => ": garantinin son günü {$when}",
            };
        }
        $what = match ($item['kind']) {
            PaymentReminders::KIND_CARD => $item['title'].' ekstresi',
            PaymentReminders::KIND_DEBT => $hidePerson ? 'Elden borcun' : $item['title'].' (geri ödeyeceğin borç)',
            PaymentReminders::KIND_RECEIVABLE => $hidePerson ? 'Elden alacağın' : $item['title'].' (senin alacağın)',
            PaymentReminders::KIND_CIRCLE => $item['title'].' (günde vereceğin)',
            PaymentReminders::KIND_CIRCLE_TURN => $item['title'].' (günde alacağın)',
            PaymentReminders::KIND_DEPOSIT => $item['title'].' (vadesi dolan hesap)',
            Deadlines::VEHICLE_TAX => $item['title'].' MTV taksiti',
            default => $item['title'],
        };
        $amount = number_format($item['amount_minor'] / 100, 2, ',', '.').' '.$item['currency'].($item['estimated'] ? ' (tahmini)' : '');

        return match ($item['kind']) {
            PaymentReminders::KIND_CANCEL => sprintf('%s: iptal için son gün %s; iptal etmezsen %s ödenecek', $what, $when, $amount),
            PaymentReminders::KIND_SALARY => sprintf('%s: sıradaki ödeme %s, yeni net %s; Maaş ve vergi dilimi sayfasında onaylayabilirsin', $what, $when, $amount),
            default => sprintf('%s: %s, %s', $what, $amount, $when),
        };
    }

    private function deadlines(): int
    {
        return count(array_filter($this->items, fn (array $i) => isset(self::DEADLINES[$i['kind']])));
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
