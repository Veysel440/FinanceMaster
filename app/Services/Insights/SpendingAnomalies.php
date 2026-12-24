<?php

namespace App\Services\Insights;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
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
 * kendinden önceki giderlerine göre değerlendirilir. Ortanca ve ortanca
 * mutlak sapma (MAD) kullanılır: tek tük büyük harcamalar ölçüyü bozmaz.
 * Değiştirilmiş z puanı Z_LIMIT'i aşan, ortancanın en az MIN_RATIO katı olan
 * ve ortancayı en az ayardaki tutar kadar geçen gider olağandışıdır; geçmişte
 * benzer tutar düzenli tekrar ediyorsa değildir. Tekrarlayan işlem ve taksit
 * planlıdır: ne aday ne geçmiştir.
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

    /** Benzer tutar: adayın bu oranı ile bu oranın tersi arasında. */
    public const SIMILAR_RATIO = 0.7;

    /** Benzer tutar en az bu kadar farklı günde görülmüşse gider olağandışı sayılmaz. */
    public const SIMILAR_DAYS = 2;

    /** Benzerlerden biri adaydan en az bu kadar gün önce olmalı (aynı haftadaki tekrar çekim normalleşmesin). */
    public const SIMILAR_AGE_DAYS = 7;

    /** Yalnızca sisteme girildiği günden en çok bu kadar gün önce tarihli giderler uyarılır (eski içe aktarma uyarı üretmez). */
    public const RECENT_DAYS = 7;

    /** Bu kadar dakikadan yeni satırlar okunmaz: kimliği alınıp henüz commit edilmemiş satır atlanmasın. */
    public const SETTLE_MINUTES = 5;

    /** Taramanın atladığı kimlik aralıkları bu kadar dakika yeniden okunur: geç commit edilen satır kaybolmasın. */
    public const GAP_MINUTES = 60;

    public const BATCH = 2000;

    /** Bir partide bundan fazla boşluk tek aralıkta birleştirilir: yeniden okuma sorgusu küçük kalır. */
    public const MAX_GAPS = 50;

    private const COLUMNS = ['id', 'user_id', 'category_id', 'type', 'source', 'currency', 'amount_minor', 'date', 'created_at'];

    /** Planlı olmayan kaynaklar. */
    public const SOURCES = [Transaction::SOURCE_MANUAL, Transaction::SOURCE_IMPORT, Transaction::SOURCE_SMS];

    /**
     * @param  list<int>  $history  Aynı kategori ve birimdeki geçmiş gider tutarları (alt birim).
     * @param  int  $minDifference  Ortancanın en az bu kadar (alt birim) aşılması gerekir.
     * @return int|null Olağandışıysa kategorinin ortanca tutarı; değilse null.
     */
    public static function typicalIfUnusual(int $amount, array $history, int $minDifference = 0): ?int
    {
        if (count($history) < self::MIN_SAMPLES) {
            return null;
        }

        $median = self::median($history);
        if ($median <= 0 || $amount < $median * self::MIN_RATIO || $amount - $median < $minDifference) {
            return null;
        }

        $mad = self::median(array_map(fn (int $x) => abs($x - $median), $history));
        $mad = max($mad, $median * self::MAD_FLOOR, 1);

        return 0.6745 * ($amount - $median) / $mad > self::Z_LIMIT ? (int) round($median) : null;
    }

    /**
     * Benzer tutar geçmişte düzenli görülmüş mü: [x·0,7 ; x/0,7] aralığında,
     * en az SIMILAR_DAYS farklı günde, daha önce uyarılmamış ve en az biri
     * adaydan SIMILAR_AGE_DAYS gün önce. Örnek: günlük küçük alışverişin
     * yanında iki haftada bir yapılan büyük market alışverişi.
     *
     * @param  list<array{0: int, 1: string, 2: bool}>  $history  [tutar, tarih, uyarılmış mı]
     */
    public static function repeatsRegularly(int $amount, string $date, array $history): bool
    {
        $low = $amount * self::SIMILAR_RATIO;
        $high = $amount / self::SIMILAR_RATIO;
        $settled = self::daysBefore($date, self::SIMILAR_AGE_DAYS);
        $days = [];
        $old = false;
        foreach ($history as [$value, $day, $alerted]) {
            if ($alerted || $value < $low || $value > $high) {
                continue;
            }
            $days[$day] = true;
            $old = $old || $day <= $settled;
        }

        return $old && count($days) >= self::SIMILAR_DAYS;
    }

    /** "Y-m-d" tarihinden $days gün öncesi. Partide az sayıda farklı tarih vardır: sonuçlar saklanır. */
    private static function daysBefore(string $date, int $days): string
    {
        /** @var array<string, string> $memo */
        static $memo = [];

        return $memo[$date.'-'.$days] ??= CarbonImmutable::createFromFormat('!Y-m-d', $date)->subDays($days)->toDateString();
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
        $settled = $now->subMinutes(self::SETTLE_MINUTES)->toDateTimeString();
        $last = $this->cursor();
        $alerts = $this->rescanGaps($now, $settled);

        while (true) {
            $rows = DB::table('transactions')
                ->where('id', '>', $last)
                ->orderBy('id')
                ->limit(self::BATCH)
                ->get(self::COLUMNS);

            // Kimlik sırasıyla oturmuş önek: ilk yeni satırda durulur. Zaman damgasız
            // satır (damga yazmayan toplu insert) oturmuş sayılır; yoksa tarama orada kalıcı olarak takılırdı.
            $ready = $rows->takeWhile(fn ($r) => $r->created_at === null || $r->created_at <= $settled);
            if ($ready->isEmpty()) {
                break;
            }

            $alerts += $this->evaluate($ready, $now);
            $this->recordGaps($last, $ready, $now);
            $last = (int) $ready->last()->id;
            $this->advance($last);

            if ($ready->count() < $rows->count() || $rows->count() < self::BATCH) {
                break;
            }
        }

        return $alerts;
    }

    /**
     * İmlecin atladığı kimlikler: o an görünmeyen (commit edilmemiş, geri alınmış ya
     * da silinmiş) satırlar. Geç commit edilen satır yalnızca bu aralıklara düşer.
     *
     * @param  Collection<int, \stdClass>  $rows
     */
    private function recordGaps(int $after, Collection $rows, CarbonImmutable $now): void
    {
        $gaps = [];
        $expected = $after + 1;
        foreach ($rows as $r) {
            if ($r->id > $expected) {
                $gaps[] = ['name' => self::CURSOR, 'from_id' => $expected, 'to_id' => $r->id - 1, 'created_at' => $now];
            }
            $expected = $r->id + 1;
        }
        // Çok delikli parti (ör. `insert ignore` atlamaları) tek aralık olur: yeniden
        // okuma görülmüş satırları da kapsar ama uyarı benzersiz olduğu için zararsızdır.
        if (count($gaps) > self::MAX_GAPS) {
            $gaps = [['to_id' => end($gaps)['to_id']] + $gaps[0]];
        }
        if ($gaps !== []) {
            DB::table('scan_gaps')->insert($gaps);
        }
    }

    /**
     * Son GAP_MINUTES'ta kaydedilmiş aralıklarda sonradan görünen satırlar
     * değerlendirilir; eski aralıklar silinir. Uyarı işlem başına benzersiz
     * olduğu için yeniden değerlendirme ikinci bildirim üretmez.
     */
    private function rescanGaps(CarbonImmutable $now, string $settled): int
    {
        $gaps = DB::table('scan_gaps')->where('name', self::CURSOR)->get(['id', 'from_id', 'to_id', 'created_at']);
        if ($gaps->isEmpty()) {
            return 0;
        }

        $expiry = $now->subMinutes(self::GAP_MINUTES)->toDateTimeString();
        [$old, $open] = $gaps->partition(fn ($g) => $g->created_at < $expiry);
        if ($old->isNotEmpty()) {
            DB::table('scan_gaps')->whereIn('id', $old->pluck('id'))->delete();
        }
        if ($open->isEmpty()) {
            return 0;
        }

        $rows = DB::table('transactions')
            ->where(function ($q) use ($open) {
                foreach ($open as $g) {
                    $q->orWhereBetween('id', [$g->from_id, $g->to_id]);
                }
            })
            ->where(fn ($q) => $q->whereNull('created_at')->orWhere('created_at', '<=', $settled))
            ->orderBy('id')
            ->get(self::COLUMNS);

        return $rows->isEmpty() ? 0 : $this->evaluate($rows, $now);
    }

    /** @param  Collection<int, \stdClass>  $rows */
    private function evaluate(Collection $rows, CarbonImmutable $now): int
    {
        // Gün, iş saat diliminde (ADR 0022). Uygunluk, giderin sisteme girildiği güne
        // göredir: tarama gecikse (zamanlayıcı kesintisi) de aday kaybolmaz.
        $today = BusinessDate::dateOf($now)->toDateString();
        // Giriş gününün RECENT_DAYS öncesi; iş saat dilimi tam saat farkıyla çalıştığı için saate göre saklanır.
        $earliest = [];
        $candidates = $rows->filter(function ($r) use ($today, &$earliest) {
            if ($r->type !== 'expense' || $r->amount_minor <= 0 || $r->category_id === null || ! in_array($r->source, self::SOURCES, true) || $r->date > $today) {
                return false;
            }
            $hour = $r->created_at === null ? null : substr($r->created_at, 0, 13);
            $from = $earliest[$hour ?? ''] ??= self::daysBefore(
                $hour === null ? $today : BusinessDate::dateOf(CarbonImmutable::createFromFormat('!Y-m-d H', $hour))->toDateString(),
                self::RECENT_DAYS,
            );

            return $r->date >= $from;
        });
        if ($candidates->isEmpty()) {
            return 0;
        }

        $users = User::whereIn('id', $candidates->pluck('user_id')->unique()->values())
            ->where('is_demo', false)
            ->whereNull('deletion_scheduled_at')
            ->where('spending_alerts', true)
            ->get()->keyBy('id');
        // Tarih, sonra kimlik sırasıyla: bir adayın geçmişindeki adaylar ondan önce değerlendirilir.
        $reversed = DB::table('transactions')->whereIn('reverses_transaction_id', $candidates->pluck('id'))
            ->groupBy('reverses_transaction_id')->selectRaw('reverses_transaction_id as id, -SUM(amount_minor) as total')->pluck('total', 'id');
        $candidates = $candidates->filter(fn ($c) => $users->has($c->user_id) && (int) $reversed->get($c->id, 0) < (int) $c->amount_minor) // Tümüyle geri alınan harcama uyarı değildir.
            ->sortBy([['date', 'asc'], ['id', 'asc']])->values();
        if ($candidates->isEmpty()) {
            return 0;
        }

        $candidates = $this->portions($candidates);
        $history = $this->history($candidates);
        $minDifference = [];
        $flagged = [];
        $flaggedIds = [];
        foreach ($candidates as $c) {
            if (isset($flaggedIds[$c->id])) {
                continue; // Bölünmüş işlemin başka payı uyarıldı; işlem başına tek uyarı.
            }
            $since = self::daysBefore($c->date, self::WINDOW_DAYS);
            $amounts = [];
            $past = [];
            // Geçmiş: pencere içinde, adaydan önceki günler ve aynı gün daha küçük kimlikler.
            // Parti sınırından bağımsızdır: aynı veri her zaman aynı sonucu verir.
            foreach ($history[$c->user_id.'|'.$c->category_id.'|'.$c->currency] ?? [] as $h) {
                if ($h->date < $since || $h->date > $c->date || ($h->date === $c->date && $h->id >= $c->id)) {
                    continue;
                }
                $amounts[] = (int) $h->amount_minor;
                $past[] = [(int) $h->amount_minor, $h->date, $h->alerted || isset($flaggedIds[$h->id])];
            }
            $min = $minDifference[$c->currency] ??= $this->minDifference($c->currency);
            $typical = self::typicalIfUnusual((int) $c->amount_minor, $amounts, $min);
            if ($typical !== null && ! self::repeatsRegularly((int) $c->amount_minor, $c->date, $past)) {
                $flagged[$c->user_id][] = [$c, $typical];
                $flaggedIds[$c->id] = true;
            }
        }
        if ($flagged === []) {
            return 0;
        }

        // Daha önce uyarılmışlar (yeniden tarama ya da yarıda kalan tarama) ve kategori adları, parti için birer sorgu.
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

    /** Ortancanın aşılması gereken en küçük fark (alt birim), para birimine göre ayardan. */
    private function minDifference(string $currency): int
    {
        $amount = config('insights.spending_min_difference.'.$currency, 0);

        return Money::of(is_numeric($amount) ? $amount : 0, Currency::from($currency))->minor;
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
     * partinin tamamı için tek sorguda; her satırın daha önce uyarılıp
     * uyarılmadığıyla. Hangi satırın hangi adayın geçmişi olduğu (tarih,
     * kimlik) evaluate() içinde ayrılır. Varsayılan kategoriler kullanıcılar
     * arasında ortak olduğu için anahtar kullanıcıyı da içerir.
     *
     * @param  Collection<int, \stdClass>  $candidates
     * @return array<string, list<\stdClass>> "kullanıcı|kategori|birim" → satırlar
     */
    private function history(Collection $candidates): array
    {
        $earliest = CarbonImmutable::parse($candidates->min('date'))->subDays(self::WINDOW_DAYS)->toDateString();

        $groups = [];
        DB::table('transactions as t')
            ->leftJoin('spending_alerts as a', 'a.transaction_id', '=', 't.id')
            ->whereIn('t.user_id', $candidates->pluck('user_id')->unique()->values())
            ->whereIn('t.currency', $candidates->pluck('currency')->unique()->values())
            ->whereBetween('t.date', [$earliest, $candidates->max('date')])
            ->where('t.type', 'expense')
            ->whereIn('t.source', self::SOURCES)
            ->tap(fn ($q) => Transaction::standing($q, 't'))
            ->whereIn('t.category_id', $candidates->pluck('category_id')->unique()->values())
            ->get(['t.id', 't.user_id', 't.category_id', 't.currency', 't.amount_minor', 't.date', DB::raw('a.id IS NOT NULL AS alerted')])
            ->each(function ($h) use (&$groups) {
                $h->alerted = (bool) $h->alerted;
                $groups[$h->user_id.'|'.$h->category_id.'|'.$h->currency][] = $h;
            });

        return $this->splitHistory($candidates, $earliest, $groups);
    }

    /**
     * Bölünmüş adayların her payı kendi kategorisinde ayrı değerlendirilir (ADR 0038).
     *
     * @param  Collection<int, \stdClass>  $candidates
     * @return Collection<int, \stdClass>
     */
    private function portions(Collection $candidates): Collection
    {
        $splits = DB::table('transaction_splits')->whereIn('transaction_id', $candidates->pluck('id'))
            ->orderBy('id')->get(['transaction_id', 'category_id', 'amount_minor'])->groupBy('transaction_id');
        if ($splits->isEmpty()) {
            return $candidates;
        }

        $out = [];
        foreach ($candidates as $c) {
            $shares = $splits->get($c->id);
            if ($shares === null) {
                $out[] = $c;

                continue;
            }
            $main = clone $c;
            $main->amount_minor = (int) $c->amount_minor - (int) $shares->sum('amount_minor');
            $out[] = $main;
            foreach ($shares as $share) {
                $part = clone $c;
                $part->category_id = $share->category_id;
                $part->amount_minor = (int) $share->amount_minor;
                $out[] = $part;
            }
        }

        return new Collection($out);
    }

    /**
     * Geçmişteki bölünmüş giderler: ana kategoriden ayrılan düşer, pay kendi kategorisine eklenir.
     *
     * @param  Collection<int, \stdClass>  $candidates
     * @param  array<string, list<\stdClass>>  $groups
     * @return array<string, list<\stdClass>>
     */
    private function splitHistory(Collection $candidates, string $earliest, array $groups): array
    {
        $shares = DB::table('transaction_splits as s')
            ->join('transactions as t', 't.id', '=', 's.transaction_id')
            ->leftJoin('spending_alerts as a', 'a.transaction_id', '=', 't.id')
            ->whereIn('s.user_id', $candidates->pluck('user_id')->unique()->values())
            ->whereBetween('t.date', [$earliest, $candidates->max('date')])
            ->where('t.type', 'expense')
            ->whereIn('t.source', self::SOURCES)
            ->tap(fn ($q) => Transaction::standing($q, 't'))
            ->get(['t.id', 't.user_id', 's.category_id', 't.currency', 's.amount_minor', 't.date', DB::raw('a.id IS NOT NULL AS alerted')]);
        if ($shares->isEmpty()) {
            return $groups;
        }

        $moved = [];
        foreach ($shares as $share) {
            $moved[$share->id] = ($moved[$share->id] ?? 0) + (int) $share->amount_minor;
        }
        foreach ($groups as $rows) {
            foreach ($rows as $h) {
                $h->amount_minor = (int) $h->amount_minor - ($moved[$h->id] ?? 0);
            }
        }
        foreach ($shares as $share) {
            $share->alerted = (bool) $share->alerted;
            $groups[$share->user_id.'|'.$share->category_id.'|'.$share->currency][] = $share;
        }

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
