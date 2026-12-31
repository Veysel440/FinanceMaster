<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\PaymentReminderNotification;
use App\Services\Planning\PaymentReminders;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Tek kullanıcının yaklaşan ödemelerini hatırlatır (ADR 0024).
 *
 * Her ödeme bir kez hatırlatılır: hak, gönderimden önce
 * payment_reminders'taki benzersiz satırla atomik olarak alınır. Aynı gün
 * iş iki kez çalışsa ya da yeniden denense de ikinci bildirim gitmez;
 * gönderim hata verirse alınan haklar geri bırakılır.
 */
class SendPaymentReminders implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    /**
     * $cards / $recurring / $debts / $deadlines: kullanıcının o kaynağı var mı (komut seçerken bilir).
     * Yoksa o kaynağın sorgusu çalışmaz.
     */
    public function __construct(
        public int $userId,
        public string $today,
        public bool $cards = true,
        public bool $recurring = true,
        public bool $debts = true,
        public bool $deadlines = true,
    ) {}

    public function handle(PaymentReminders $reminders): void
    {
        $user = User::find($this->userId);
        $days = (int) $user?->payment_reminder_days;
        if ($user === null || $days <= 0 || $user->is_demo || $user->deletion_scheduled_at !== null) {
            return;
        }

        $items = $reminders->upcoming($user->id, $days, CarbonImmutable::parse($this->today, BusinessDate::timezone()), $this->cards, $this->recurring, $this->debts, $this->deadlines);
        $claimed = $this->claim($user->id, $items);
        if ($claimed === []) {
            return;
        }

        try {
            $user->notify(new PaymentReminderNotification($claimed, $this->today));
        } catch (Throwable $e) {
            foreach ($claimed as $item) {
                DB::table('payment_reminders')->where($this->key($user->id, $item))->delete();
            }

            throw $e;
        }
    }

    /**
     * Daha önce hatırlatılmamış kalemleri alır.
     *
     * @param  list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}>  $items
     * @return list<array{kind: string, ref_id: int, due_on: string, title: string, amount_minor: int|null, currency: string, estimated: bool}>
     */
    private function claim(int $userId, array $items): array
    {
        if ($items === []) {
            return [];
        }

        // Pencere birkaç gün sürer; çoğu kalem daha önce hatırlatılmıştır. Onlar
        // tek okumayla elenir, yalnızca yeniler için yazma denenir.
        $seen = DB::table('payment_reminders')
            ->where('user_id', $userId)
            ->whereBetween('due_on', [min(array_column($items, 'due_on')), max(array_column($items, 'due_on'))])
            ->get(['kind', 'ref_id', 'due_on'])
            ->mapWithKeys(fn ($r) => [$r->kind.'|'.$r->ref_id.'|'.substr((string) $r->due_on, 0, 10) => true]);

        $claimed = [];
        foreach ($items as $item) {
            if ($seen->has($item['kind'].'|'.$item['ref_id'].'|'.$item['due_on'])) {
                continue;
            }
            // Eşzamanlı ikinci iş aynı kalemi alamaz: benzersiz dizin karar verir.
            $row = $this->key($userId, $item) + ['created_at' => now()];
            if (DB::table('payment_reminders')->insertOrIgnore($row) === 1) {
                $claimed[] = $item;
            }
        }

        return $claimed;
    }

    /**
     * @param  array{kind: string, ref_id: int, due_on: string}  $item
     * @return array{user_id: int, kind: string, ref_id: int, due_on: string}
     */
    private function key(int $userId, array $item): array
    {
        return ['user_id' => $userId, 'kind' => $item['kind'], 'ref_id' => $item['ref_id'], 'due_on' => $item['due_on']];
    }
}
