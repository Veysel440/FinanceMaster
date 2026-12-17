<?php

namespace App\Notifications;

use App\Domain\Money\Money;
use App\Models\BudgetAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Bütçe eşiği uyarısı. $threshold 80 ise "limite yaklaşıldı", 100 ise
 * "limit aşıldı" anlamına gelir. Tutarlar uyarının oluştuğu andaki hâlidir
 * (BudgetAlert satırında saklanır), gönderim gecikse bile değişmez.
 */
class BudgetLimitExceededNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $threshold;

    public function __construct(public BudgetAlert $alert)
    {
        $this->threshold = $alert->threshold;
    }

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    private function exceeded(): bool
    {
        return $this->threshold >= 100;
    }

    private function money(Money $value): string
    {
        return number_format($value->abs()->minor / 100, 2, ',', '.').' '.$value->currency->value;
    }

    public function toArray($notifiable): array
    {
        $category = $this->alert->budget->category->name;
        $spent = $this->alert->spent();
        $limit = $this->alert->limit();
        $remaining = $limit->minus($spent);
        // Sınır devirle değişmişse (ADR 0041) kullanıcının yazdığı tutardan farklıdır.
        $shown = $this->money($limit->isNegative() ? Money::zero($limit->currency) : $limit)
            .($limit->minor === $this->alert->budget->amount->minor ? '' : ', devir dahil');

        $body = $this->exceeded()
            ? sprintf(
                '%s bütçen %s aşıldı (harcanan %s / limit %s).',
                $category, $this->money($remaining), $this->money($spent), $shown,
            )
            : sprintf(
                '%s bütçenin %%%d\'ini kullandın; %s kaldı (harcanan %s / limit %s).',
                $category, $this->threshold, $this->money($remaining), $this->money($spent), $shown,
            );

        return [
            'title' => $this->exceeded() ? 'Bütçe limiti aşıldı' : 'Bütçe limitine yaklaşıldı',
            'body' => $body,
            'budget_id' => $this->alert->budget_id,
            'threshold' => $this->threshold,
            'url' => '/budgets',
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line($data['body'])
            ->action('Bütçeni kontrol et', rtrim(config('app.frontend_url'), '/').'/budgets')
            ->line('Harcamalarını gözden geçirmek için bütçe sayfasını ziyaret edebilirsin.');
    }
}
