<?php

namespace App\Notifications;

use App\Models\Budget;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Bütçe eşiği uyarısı. $threshold 80 ise "limite yaklaşıldı",
 * 100 ise "limit aşıldı" anlamına gelir. Tutarlar ondalık metin olarak taşınır.
 */
class BudgetLimitExceededNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public Budget $budget,
        public string $spent,
        public string $remaining,
        public int $threshold = 100,
    ) {}

    public function via($notifiable): array
    {
        return ['mail', 'database'];
    }

    private function exceeded(): bool
    {
        return $this->threshold >= 100;
    }

    private function money(string $value): string
    {
        return number_format(abs((float) $value), 2, ',', '.');
    }

    public function toArray($notifiable): array
    {
        $category = $this->budget->category->name;

        $body = $this->exceeded()
            ? sprintf(
                '%s bütçen %s %s aşıldı (harcanan %s / limit %s).',
                $category,
                $this->money($this->remaining),
                $notifiable->currency,
                $this->money($this->spent),
                $this->money((string) $this->budget->amount),
            )
            : sprintf(
                '%s bütçenin %%%d\'ini kullandın; %s %s kaldı (harcanan %s / limit %s).',
                $category,
                $this->threshold,
                $this->money($this->remaining),
                $notifiable->currency,
                $this->money($this->spent),
                $this->money((string) $this->budget->amount),
            );

        return [
            'title'     => $this->exceeded() ? 'Bütçe limiti aşıldı' : 'Bütçe limitine yaklaşıldı',
            'body'      => $body,
            'budget_id' => $this->budget->id,
            'threshold' => $this->threshold,
        ];
    }

    public function toMail($notifiable): MailMessage
    {
        $data = $this->toArray($notifiable);

        return (new MailMessage)
            ->subject($data['title'])
            ->greeting('Merhaba ' . $notifiable->name . ',')
            ->line($data['body'])
            ->action('Bütçeni kontrol et', rtrim(config('app.frontend_url'), '/') . '/budgets')
            ->line('Harcamalarını gözden geçirmek için bütçe sayfasını ziyaret edebilirsin.');
    }
}
