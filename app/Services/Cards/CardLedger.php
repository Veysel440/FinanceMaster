<?php

namespace App\Services\Cards;

use App\Models\Account;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * Kartların belli bir penceredeki günlük hareket defteri: her kart için gün
 * başına net harcama (gider − iade) ve karta gelen ödeme (transfer).
 *
 * İki gruplu sorguyla yüklenir; sonra herhangi bir alt aralığın toplamı
 * önek toplamlarıyla ikili aramayla O(log g) sürede bulunur (g: hareketli
 * gün sayısı). Böylece kart ve dönem sayısı arttıkça sorgu sayısı artmaz.
 */
final class CardLedger
{
    /**
     * @param  array<int, array{days: list<string>, sums: list<int>}>  $spent  Kart → sıralı günler ve önek toplamları.
     * @param  array<int, array{days: list<string>, sums: list<int>}>  $paid
     */
    private function __construct(private array $spent, private array $paid) {}

    /** Ortak okumada yüklenen süre: ödeme düzeninin baktığı altı ay, bir ekstre dönemi ve son ödeme payı. */
    private const SHARED_DAYS = 300;

    /** Kullanıcının arşivlenmemiş bütün kartları; ortak okumada bir kez, en geniş süreyle okunur. */
    public static function forUser(int $userId, CarbonImmutable $from, CarbonImmutable $today): self
    {
        $load = fn (CarbonImmutable $first) => self::load(Account::activeOf($userId)->where('type', Account::CREDIT_CARD)->modelKeys(), $first, $today);
        $wide = $today->subDays(self::SHARED_DAYS);

        return SharedReads::active() && $from >= $wide ? SharedReads::get('cards:'.$userId.':'.$today->toDateString(), fn () => $load($wide)) : $load($from);
    }

    /** @param  list<int>  $accountIds */
    public static function load(array $accountIds, CarbonImmutable $from, CarbonImmutable $to): self
    {
        if ($accountIds === [] || $from->greaterThan($to)) {
            return new self([], []);
        }
        $range = [$from->toDateString(), $to->toDateString()];

        $spent = Transaction::whereIn('account_id', $accountIds)
            ->whereBetween('date', $range)
            ->groupBy('account_id', 'date')
            ->orderBy('account_id')->orderBy('date')
            ->selectRaw("account_id, date, SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE -amount_minor END) as net")
            ->toBase()
            ->get();

        $paid = Transfer::whereIn('to_account_id', $accountIds)
            ->whereBetween('date', $range)
            ->groupBy('to_account_id', 'date')
            ->orderBy('to_account_id')->orderBy('date')
            ->selectRaw('to_account_id as account_id, date, SUM(amount_minor) as net')
            ->toBase()
            ->get();

        return new self(self::prefix($spent), self::prefix($paid));
    }

    /** Kartın $from–$to (dahil) arasındaki net harcaması. */
    public function spent(int $accountId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return self::between($this->spent[$accountId] ?? null, $from, $to);
    }

    /** Karta $from–$to (dahil) arasında gelen ödemeler. */
    public function paid(int $accountId, CarbonImmutable $from, CarbonImmutable $to): int
    {
        return self::between($this->paid[$accountId] ?? null, $from, $to);
    }

    /**
     * @param  iterable<object{account_id: int|string, date: string, net: int|string|null}>  $rows  Kart ve güne göre sıralı.
     * @return array<int, array{days: list<string>, sums: list<int>}>
     */
    private static function prefix(iterable $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            $id = (int) $row->account_id;
            $out[$id] ??= ['days' => [], 'sums' => [0]];
            $out[$id]['days'][] = substr((string) $row->date, 0, 10);
            $out[$id]['sums'][] = end($out[$id]['sums']) + (int) $row->net;
        }

        return $out;
    }

    /** @param  array{days: list<string>, sums: list<int>}|null  $book */
    private static function between(?array $book, CarbonImmutable $from, CarbonImmutable $to): int
    {
        if ($book === null || $from->greaterThan($to)) {
            return 0;
        }

        return $book['sums'][self::upper($book['days'], $to->toDateString())]
            - $book['sums'][self::lower($book['days'], $from->toDateString())];
    }

    /** $day'den küçük gün sayısı. @param  list<string>  $days */
    private static function lower(array $days, string $day): int
    {
        [$lo, $hi] = [0, count($days)];
        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            $days[$mid] < $day ? $lo = $mid + 1 : $hi = $mid;
        }

        return $lo;
    }

    /** $day'e eşit ya da küçük gün sayısı. @param  list<string>  $days */
    private static function upper(array $days, string $day): int
    {
        [$lo, $hi] = [0, count($days)];
        while ($lo < $hi) {
            $mid = ($lo + $hi) >> 1;
            $days[$mid] <= $day ? $lo = $mid + 1 : $hi = $mid;
        }

        return $lo;
    }
}
