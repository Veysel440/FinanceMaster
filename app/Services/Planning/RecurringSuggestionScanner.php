<?php

namespace App\Services\Planning;

use App\Models\User;
use App\Notifications\RecurringSuggestionNotification;
use App\Services\Categorization\CategorySuggester;
use App\Services\Insights\ClaimConflict;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Düzenli ödemeden kural önerisi (ADR 0027). Yeni işlemler birincil anahtar
 * üzerinde ilerleyen bir imleçle okunur; yalnızca yeni bir kayıt gelen seriler
 * için RecurringDetector çalıştırılır. Seri düzenliyse ve daha önce
 * bildirilmemiş ya da gizlenmemişse kullanıcıya tek bildirim gider:
 * "Tekrarlayan işlem olarak ekleyelim mi?". Kural tek tıkla oluşturulur
 * (RecurringRuleController::accept).
 */
final class RecurringSuggestionScanner
{
    public const CURSOR = 'recurring_suggestions';

    /** Bu kadar dakikadan yeni satırlarda durulur: kimliği alınıp henüz commit edilmemiş satır atlanmasın. */
    public const SETTLE_MINUTES = 5;

    /** Bir okuma partisindeki kimlik aralığı. */
    public const BATCH = 5000;

    /** Tespit, bu kadar kullanıcı için tek seferde yapılır (bellek sınırı). */
    public const USERS_PER_QUERY = 200;

    public function __construct(private RecurringDetector $detector) {}

    /** @return int Bildirilen seri sayısı. */
    public function scan(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $last = $this->cursor();
        $upTo = $this->settledUpTo($last, $now->subMinutes(self::SETTLE_MINUTES));
        $today = CarbonImmutable::parse($now->setTimezone(BusinessDate::timezone())->toDateString());

        $count = 0;
        while ($last < $upTo) {
            $to = min($upTo, $last + self::BATCH);
            $count += $this->evaluate($this->touchedSeries($last, $to), $today);
            $this->advance($to);
            $last = $to;
        }

        return $count;
    }

    /**
     * Aralıktaki planlı olmayan, açıklamalı kayıtların seri anahtarları ve hesapları.
     *
     * @return array{0: array<int, array<string, true>>, 1: list<int>} [kullanıcı → anahtar kümesi, hesaplar]
     */
    private function touchedSeries(int $from, int $to): array
    {
        $touched = [];
        $accounts = [];
        DB::table('transactions')
            ->where('id', '>', $from)->where('id', '<=', $to)
            ->whereNull('recurring_rule_id')
            ->whereNull('installment_plan_id')
            ->whereNull('loan_id')
            ->whereNull('term_deposit_id')
            ->whereNull('zakat_payment_id')
            ->whereNotNull('description')
            ->distinct()
            ->get(['user_id', 'account_id', 'type', 'description'])
            ->each(function ($r) use (&$touched, &$accounts) {
                $text = CategorySuggester::normalize($r->description);
                if ($text !== '') {
                    $touched[(int) $r->user_id][RecurringDetector::key((int) $r->account_id, $r->type, $text)] = true;
                    $accounts[(int) $r->account_id] = true;
                }
            });

        return [$touched, array_keys($accounts)];
    }

    /** @param  array{0: array<int, array<string, true>>, 1: list<int>}  $batch */
    private function evaluate(array $batch, CarbonImmutable $today): int
    {
        [$touched, $accounts] = $batch;
        if ($touched === []) {
            return 0;
        }
        $count = 0;
        foreach (array_chunk(array_keys($touched), self::USERS_PER_QUERY) as $chunk) {
            $users = User::whereIn('id', $chunk)
                ->where('is_demo', false)
                ->whereNull('deletion_scheduled_at')
                ->where('recurring_suggestions', true)
                ->get()->keyBy('id');
            if ($users->isEmpty()) {
                continue;
            }

            $pending = [];
            foreach ($this->detector->detectMany($users->keys()->all(), $today, $accounts) as $userId => $found) {
                $found = array_values(array_filter($found, fn (array $s) => isset($touched[$userId][$s['key']])));
                if ($found !== []) {
                    $pending[$userId] = $found;
                }
            }
            if ($pending !== []) {
                $count += $this->notifyAll($users, $pending);
            }
        }

        return $count;
    }

    /**
     * Önceden bildirilmiş ya da gizlenmiş seriler elenir; kalanlar iki toplu
     * yazımla (kayıtlar ve bildirimler) tek işlemde yazılır. Eşzamanlı bir
     * tarama araya girdiyse işlem geri alınır ve kullanıcı kullanıcı,
     * satır satır sahiplenilir.
     *
     * @param  Collection<int, User>  $users
     * @param  array<int, non-empty-list<array<string, mixed>>>  $pending
     */
    private function notifyAll($users, array $pending): int
    {
        $seen = DB::table('recurring_suggestion_notices')->whereIn('user_id', array_keys($pending))
            ->get(['user_id', 'series_key'])->mapWithKeys(fn ($r) => [$r->user_id.'|'.$r->series_key => true]);
        foreach ($pending as $userId => $found) {
            $found = array_values(array_filter($found, fn (array $s) => ! $seen->has($userId.'|'.$s['key'])));
            if ($found === []) {
                unset($pending[$userId]);
            } else {
                $pending[$userId] = $found;
            }
        }
        if ($pending === []) {
            return 0;
        }

        try {
            return DB::transaction(function () use ($users, $pending) {
                $rows = [];
                foreach ($pending as $userId => $found) {
                    foreach ($found as $s) {
                        $rows[] = ['user_id' => $userId, 'series_key' => $s['key'], 'notified_at' => now(), 'created_at' => now()];
                    }
                }
                if (DB::table('recurring_suggestion_notices')->insertOrIgnore($rows) !== count($rows)) {
                    throw new ClaimConflict;
                }
                DB::table('notifications')->insert(array_map(
                    fn (int $userId) => $this->notificationRow($users[$userId], $pending[$userId]),
                    array_keys($pending),
                ));

                return count($rows);
            });
        } catch (ClaimConflict) {
        }

        $count = 0;
        foreach ($pending as $userId => $found) {
            $count += $this->notify($users[$userId], $found);
        }

        return $count;
    }

    /**
     * Yavaş yol: seriler satır satır sahiplenilir (benzersiz kullanıcı+anahtar);
     * alınabilenler tek bildirimle, aynı DB işleminde gönderilir.
     *
     * @param  non-empty-list<array<string, mixed>>  $found
     */
    private function notify(User $user, array $found): int
    {
        return DB::transaction(function () use ($user, $found) {
            $claimed = array_values(array_filter($found, fn (array $s) => DB::table('recurring_suggestion_notices')->insertOrIgnore([
                'user_id' => $user->id, 'series_key' => $s['key'], 'notified_at' => now(), 'created_at' => now(),
            ]) === 1));
            if ($claimed === []) {
                return 0;
            }
            $user->notify(new RecurringSuggestionNotification($claimed));

            return count($claimed);
        });
    }

    /**
     * Laravel'in veritabanı kanalının yazdığı satırın aynısı (toplu yazım için).
     *
     * @param  non-empty-list<array<string, mixed>>  $found
     * @return array<string, mixed>
     */
    private function notificationRow(User $user, array $found): array
    {
        $notification = new RecurringSuggestionNotification($found);

        return [
            'id' => (string) Str::uuid(),
            'type' => $notification::class,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode($notification->toArray($user), JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    /** İlk oturmamış satırın bir öncesi; hepsi oturmuşsa en büyük kimlik. */
    private function settledUpTo(int $last, CarbonImmutable $settled): int
    {
        $fresh = DB::table('transactions')->where('id', '>', $last)
            ->where('created_at', '>', $settled->toDateTimeString())->min('id');

        return $fresh !== null ? (int) $fresh - 1 : (int) DB::table('transactions')->max('id');
    }

    /** İlk çalışmada imleç en son işleme konur: geçmiş, bildirim üretmez. */
    private function cursor(): int
    {
        $last = DB::table('scan_cursors')->where('name', self::CURSOR)->value('last_id');
        if ($last !== null) {
            return (int) $last;
        }
        DB::table('scan_cursors')->insertOrIgnore(['name' => self::CURSOR, 'last_id' => (int) DB::table('transactions')->max('id'), 'updated_at' => now()]);

        return (int) DB::table('scan_cursors')->where('name', self::CURSOR)->value('last_id');
    }

    private function advance(int $last): void
    {
        DB::table('scan_cursors')->where('name', self::CURSOR)->where('last_id', '<', $last)
            ->update(['last_id' => $last, 'updated_at' => now()]);
    }
}
