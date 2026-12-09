<?php

namespace App\Services\Insights;

use App\Models\Category;
use App\Models\Transaction;
use App\Models\User;
use App\Notifications\SpendingAlertNotification;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Olağandışı harcama uyarısı (ADR 0026). Yeni giderler birincil anahtar
 * üzerinde ilerleyen bir imleçle taranır: elle, içe aktarma ve SMS yolu
 * (toplu insert olay tetiklemez) aynı şekilde yakalanır.
 *
 * Bir gider, aynı kategori ve para birimindeki son WINDOW_DAYS günün
 * giderlerine göre değerlendirilir. Ortanca ve ortanca mutlak sapma (MAD)
 * kullanılır: tek tük büyük harcamalar ölçüyü bozmaz. Değiştirilmiş z puanı
 * Z_LIMIT'i aşan ve ortancanın en az MIN_RATIO katı olan gider olağandışıdır.
 * Tekrarlayan işlem ve taksit planlıdır: ne aday ne geçmiştir.
 */
final class SpendingAnomalies
{
    public const CURSOR = 'spending_alerts';

    /** Kıyas penceresi (gün). */
    public const WINDOW_DAYS = 180;

    /** Bundan az geçmiş varsa karar verilmez. */
    public const MIN_SAMPLES = 8;

    /** Değiştirilmiş z puanı eşiği (Iglewicz–Hoaglin). */
    public const Z_LIMIT = 3.5;

    /** Ortancanın en az bu katı. */
    public const MIN_RATIO = 2;

    /** Hep aynı tutar harcanan kategoride MAD sıfırdır; ortancanın bu oranı taban alınır. */
    public const MAD_FLOOR = 0.1;

    /** Yalnızca son bu kadar günün tarihli giderleri uyarılır (eski içe aktarma uyarı üretmez). */
    public const RECENT_DAYS = 7;

    /** Bu kadar dakikadan yeni satırlar okunmaz: kimliği alınıp henüz commit edilmemiş satır atlanmasın. */
    public const SETTLE_MINUTES = 5;

    public const BATCH = 2000;

    /** Planlı olmayan kaynaklar. */
    public const SOURCES = [Transaction::SOURCE_MANUAL, Transaction::SOURCE_IMPORT, Transaction::SOURCE_SMS];

    /**
     * @param  list<int>  $history  Aynı kategori ve birimdeki geçmiş gider tutarları (alt birim).
     * @return int|null Olağandışıysa kategorinin ortanca tutarı; değilse null.
     */
    public static function typicalIfUnusual(int $amount, array $history): ?int
    {
        if (count($history) < self::MIN_SAMPLES) {
            return null;
        }

        $median = self::median($history);
        if ($median <= 0 || $amount < $median * self::MIN_RATIO) {
            return null;
        }

        $mad = self::median(array_map(fn (int $x) => abs($x - $median), $history));
        $mad = max($mad, $median * self::MAD_FLOOR, 1);

        return 0.6745 * ($amount - $median) / $mad > self::Z_LIMIT ? (int) round($median) : null;
    }

    /** @param  list<int|float>  $values */
    private static function median(array $values): float
    {
        sort($values);
        $n = count($values);
        $mid = intdiv($n, 2);

        return $n % 2 === 1 ? (float) $values[$mid] : ($values[$mid - 1] + $values[$mid]) / 2;
    }

    /** Yeni giderleri tarar, uyarıları yazar. @return int Yazılan uyarı sayısı. */
    public function scan(?CarbonImmutable $now = null): int
    {
        $now ??= CarbonImmutable::now();
        $settled = $now->subMinutes(self::SETTLE_MINUTES);
        $last = $this->cursor();
        $alerts = 0;

        while (true) {
            $rows = DB::table('transactions')
                ->where('id', '>', $last)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->get(['id', 'user_id', 'category_id', 'type', 'source', 'currency', 'amount_minor', 'date', 'created_at']);

            // Kimlik sırasıyla oturmuş önek: ilk yeni satırda durulur. Zaman damgasız
            // satır (damga yazmayan toplu insert) oturmuş sayılır; yoksa tarama orada kalıcı olarak takılırdı.
            $ready = $rows->takeWhile(fn ($r) => $r->created_at === null || $r->created_at <= $settled->toDateTimeString());
            if ($ready->isEmpty()) {
                break;
            }

            $alerts += $this->evaluate($ready, $now);
            $last = (int) $ready->last()->id;
            $this->advance($last);

            if ($ready->count() < $rows->count() || $rows->count() < self::BATCH) {
                break;
            }
        }

        return $alerts;
    }

    /** @param  Collection<int, \stdClass>  $rows */
    private function evaluate(Collection $rows, CarbonImmutable $now): int
    {
        // Gün, iş saat diliminde (ADR 0022).
        $local = $now->setTimezone(BusinessDate::timezone());
        $from = $local->subDays(self::RECENT_DAYS)->toDateString();
        $today = $local->toDateString();
        $candidates = $rows->filter(fn ($r) => $r->type === 'expense'
            && $r->category_id !== null
            && in_array($r->source, self::SOURCES, true)
            && $r->date >= $from && $r->date <= $today);
        if ($candidates->isEmpty()) {
            return 0;
        }

        $users = User::whereIn('id', $candidates->pluck('user_id')->unique()->values())
            ->where('is_demo', false)
            ->whereNull('deletion_scheduled_at')
            ->where('spending_alerts', true)
            ->get()->keyBy('id');
        $candidates = $candidates->filter(fn ($c) => $users->has($c->user_id))->values();
        if ($candidates->isEmpty()) {
            return 0;
        }

        $history = $this->history($candidates);
        $flagged = [];
        foreach ($candidates as $c) {
            $since = CarbonImmutable::parse($c->date)->subDays(self::WINDOW_DAYS)->toDateString();
            $amounts = [];
            foreach ($history[$c->user_id.'|'.$c->category_id.'|'.$c->currency] ?? [] as $h) {
                if ($h->date >= $since && $h->date <= $c->date) {
                    $amounts[] = (int) $h->amount_minor;
                }
            }
            $typical = self::typicalIfUnusual((int) $c->amount_minor, $amounts);
            if ($typical !== null) {
                $flagged[$c->user_id][] = [$c, $typical];
            }
        }
        if ($flagged === []) {
            return 0;
        }

        // Daha önce uyarılmışlar (yarıda kalan tarama yeniden okursa) ve kategori adları, parti için birer sorgu.
        $all = array_merge(...array_values($flagged));
        $seen = DB::table('spending_alerts')->whereIn('transaction_id', array_map(fn ($f) => $f[0]->id, $all))->pluck('transaction_id')->flip();
        $names = Category::whereIn('id', array_unique(array_map(fn ($f) => $f[0]->category_id, $all)))->pluck('name', 'id');

        $pending = [];
        foreach ($flagged as $userId => $items) {
            $items = array_values(array_filter($items, fn ($f) => ! $seen->has($f[0]->id)));
            if ($items !== []) {
                $pending[$userId] = $items;
            }
        }
        if ($pending === []) {
            return 0;
        }

        try {
            // Hızlı yol: partinin bütün uyarıları ve bildirimleri iki toplu yazımla, tek işlemde.
            return DB::transaction(function () use ($pending, $users, $names) {
                $rows = array_merge(...array_map(fn (array $items) => array_map($this->alertRow(...), $items), array_values($pending)));
                if (DB::table('spending_alerts')->insertOrIgnore($rows) !== count($rows)) {
                    throw new ClaimConflict;
                }
                DB::table('notifications')->insert(array_map(
                    fn (int $userId) => $this->notificationRow($users[$userId], $pending[$userId], $names),
                    array_keys($pending),
                ));

                return count($rows);
            });
        } catch (ClaimConflict) {
        }

        // Eşzamanlı bir tarama araya girdi: kullanıcı kullanıcı, yalnızca bu taramanın aldıkları.
        $alerts = 0;
        foreach ($pending as $userId => $items) {
            $alerts += $this->alertUser($users[$userId], $items, $names);
        }

        return $alerts;
    }

    /** @param  array{0: \stdClass, 1: int}  $f */
    private function alertRow(array $f): array
    {
        return [
            'user_id' => (int) $f[0]->user_id, 'transaction_id' => (int) $f[0]->id,
            'amount_minor' => (int) $f[0]->amount_minor, 'typical_minor' => $f[1], 'created_at' => now(),
        ];
    }

    /**
     * Laravel'in veritabanı kanalının yazdığı satırın aynısı (toplu yazım için).
     *
     * @param  non-empty-list<array{0: \stdClass, 1: int}>  $items
     * @param  Collection<int, string>  $names
     * @return array<string, mixed>
     */
    private function notificationRow(User $user, array $items, Collection $names): array
    {
        $notification = $this->notification($items, $names);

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

    /**
     * Yavaş yol: uyarıları satır satır sahiplenir, alabildiklerini tek bildirimle
     * gönderir, aynı DB işleminde.
     *
     * @param  list<array{0: \stdClass, 1: int}>  $items
     * @param  Collection<int, string>  $names
     */
    private function alertUser(User $user, array $items, Collection $names): int
    {
        return DB::transaction(function () use ($user, $items, $names) {
            $claimed = array_values(array_filter($items, fn ($f) => DB::table('spending_alerts')->insertOrIgnore($this->alertRow($f)) === 1));
            if ($claimed === []) {
                return 0;
            }
            $user->notify($this->notification($claimed, $names));

            return count($claimed);
        });
    }

    /**
     * @param  non-empty-list<array{0: \stdClass, 1: int}>  $items
     * @param  Collection<int, string>  $names
     */
    private function notification(array $items, Collection $names): SpendingAlertNotification
    {
        return new SpendingAlertNotification(array_map(fn ($f) => [
            'transaction_id' => (int) $f[0]->id,
            'category' => (string) ($names[$f[0]->category_id] ?? ''),
            'amount_minor' => (int) $f[0]->amount_minor,
            'typical_minor' => $f[1],
            'currency' => $f[0]->currency,
            'date' => $f[0]->date,
        ], $items));
    }

    /**
     * Adayların (kullanıcı, kategori, birim) gruplarındaki geçmiş giderler,
     * partinin tamamı için tek sorguda; adaylar hariç. Varsayılan kategoriler
     * kullanıcılar arasında ortak olduğu için anahtar kullanıcıyı da içerir.
     *
     * @param  Collection<int, \stdClass>  $candidates
     * @return array<string, list<\stdClass>> "kullanıcı|kategori|birim" → satırlar
     */
    private function history(Collection $candidates): array
    {
        $earliest = CarbonImmutable::parse($candidates->min('date'))->subDays(self::WINDOW_DAYS)->toDateString();

        $groups = [];
        DB::table('transactions')
            ->whereIn('user_id', $candidates->pluck('user_id')->unique()->values())
            ->whereIn('currency', $candidates->pluck('currency')->unique()->values())
            ->whereBetween('date', [$earliest, $candidates->max('date')])
            ->where('type', 'expense')
            ->whereIn('source', self::SOURCES)
            ->whereIn('category_id', $candidates->pluck('category_id')->unique()->values())
            ->whereNotIn('id', $candidates->pluck('id'))
            ->get(['user_id', 'category_id', 'currency', 'amount_minor', 'date'])
            ->each(function ($h) use (&$groups) {
                $groups[$h->user_id.'|'.$h->category_id.'|'.$h->currency][] = $h;
            });

        return $groups;
    }

    /** İlk çalışmada imleç en son işleme konur: geçmiş uyarı üretmez. */
    private function cursor(): int
    {
        $last = DB::table('scan_cursors')->where('name', self::CURSOR)->value('last_id');
        if ($last !== null) {
            return (int) $last;
        }

        $start = (int) DB::table('transactions')->max('id');
        DB::table('scan_cursors')->insertOrIgnore(['name' => self::CURSOR, 'last_id' => $start, 'updated_at' => now()]);

        return (int) DB::table('scan_cursors')->where('name', self::CURSOR)->value('last_id');
    }

    private function advance(int $last): void
    {
        DB::table('scan_cursors')->where('name', self::CURSOR)->where('last_id', '<', $last)
            ->update(['last_id' => $last, 'updated_at' => now()]);
    }
}
