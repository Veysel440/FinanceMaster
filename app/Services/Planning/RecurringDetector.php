<?php

namespace App\Services\Planning;

use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Elle girilmiş kayıtlardaki düzenli ödemeleri ve gelirleri bulur (abonelik,
 * fatura, kira, maaş); kullanıcıya kural olarak eklemesi önerilir.
 *
 * Bir seri: aynı hesap, aynı tür ve aynı (normalleştirilmiş) açıklama.
 * Seri düzenli sayılırsa:
 * - en az MIN_OCCURRENCES kayıt var,
 * - ardışık kayıtlar arası sürelerin ortancası dönemin sınırları içinde
 *   (aylık 26-35, haftalık 6-8 gün) ve hiçbiri bu sınırlardan çok sapmıyor
 *   (bir kez erken ya da geç ödeme seriyi bozmaz),
 * - en büyük tutar en küçüğün iki katını geçmiyor (faturalar değişebilir,
 *   ama düzensiz harcama seri sayılmaz),
 * - seri sürüyor: son kayıt bir dönemden fazla gecikmemiş.
 * Yıllık ödeme (yearly, ADR 0055) yalnızca sayfada, tek kullanıcı için aranır.
 * Aynı hesapta aynı açıklamalı ya da aynı kategoride benzer tutarlı bir kural
 * zaten varsa öneri yapılmaz.
 */
class RecurringDetector
{
    public const LOOKBACK_DAYS = 200;

    public const MIN_OCCURRENCES = 3;

    /** Sıklık => [en kısa aralık, en uzun aralık, tek seferlik sapma payı] (gün). */
    private const PERIODS = ['weekly' => [6, 8, 2], 'monthly' => [26, 35, 9]];

    /** Yıllık ödemede iki kayıt arası (gün). */
    private const YEARLY = [350, 380];

    /**
     * @return list<array{key: string, description: string, account_id: int, account: string, category_id: int, category: string, type: string, amount_minor: int, currency: string, amount_varies: bool, frequency: string, occurrences: int, last_date: string, next_date: string}>
     */
    public function detect(int $userId, ?CarbonImmutable $today = null): array
    {
        return $this->detectMany([$userId], $today)[$userId] ?? [];
    }

    /**
     * Birden çok kullanıcı için, kullanıcı sayısından bağımsız dört sorguda.
     * $accountIds verilirse yalnızca o hesapların serileri incelenir (tarayıcı,
     * yeni kayıt gelen hesaplarla sınırlar). Satırlar modele çevrilmez.
     *
     * @param  list<int>  $userIds
     * @param  list<int>|null  $accountIds
     * @return array<int, list<array{key: string, description: string, account_id: int, account: string, category_id: int, category: string, type: string, amount_minor: int, currency: string, amount_varies: bool, frequency: string, occurrences: int, last_date: string, next_date: string}>>
     */
    public function detectMany(array $userIds, ?CarbonImmutable $today = null, ?array $accountIds = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        // Hesap listesi verildiyse birincil anahtarla okunur, kullanıcı PHP'de süzülür:
        // iki IN listesiyle MySQL yanlış dizini seçebiliyor (300 kullanıcıda 250 ms → 5 ms).
        $owners = array_flip($userIds);
        $accounts = ($accountIds !== null
            ? DB::table('accounts')->whereIn('id', $accountIds)
            : DB::table('accounts')->whereIn('user_id', $userIds))
            ->whereNull('archived_at')
            ->get(['id', 'user_id', 'name'])
            ->filter(fn ($a) => isset($owners[$a->user_id]))
            ->pluck('name', 'id');
        if ($accounts->isEmpty()) {
            return [];
        }

        $groups = [];
        $reversed = [];
        DB::table('transactions')
            ->whereIn('user_id', $userIds)
            ->whereNotNull('description')
            ->whereIn('account_id', $accounts->keys())
            ->whereBetween('date', [$today->subDays(self::LOOKBACK_DAYS)->toDateString(), $today->toDateString()])
            ->orderBy('date')->orderBy('id')
            ->get(['id', 'user_id', 'account_id', 'category_id', 'type', 'amount_minor', 'currency', 'date', 'description', 'recurring_rule_id', 'installment_plan_id', 'loan_id', 'term_deposit_id', 'zakat_payment_id', 'reverses_transaction_id'])
            ->each(function ($t) use (&$groups, &$reversed) {
                if ($t->reverses_transaction_id !== null) {
                    $reversed[(int) $t->reverses_transaction_id] = ($reversed[(int) $t->reverses_transaction_id] ?? 0) - (int) $t->amount_minor;

                    return;
                }
                // Kurala, taksit planına, krediye, vadeli hesaba ya da zekâta bağlı kayıt oradan yönetilir. Koşul SQL'de değil:
                // MySQL "IS NULL" için o sütunun dizinini seçip bütün kullanıcıların kayıtlarını tarıyordu.
                if ($t->recurring_rule_id !== null || $t->installment_plan_id !== null || $t->loan_id !== null || $t->term_deposit_id !== null || $t->zakat_payment_id !== null) {
                    return;
                }
                $text = CategorySuggester::normalize($t->description);
                if ($text !== '') {
                    $groups["{$t->account_id}|{$t->type}|{$text}"][] = $t;
                }
            });

        // Ters kayıt ve tümüyle geri alınan harcama seriye girmez (ADR 0071).
        if ($reversed !== []) {
            $groups = array_filter(array_map(fn (array $series) => array_values(array_filter($series, fn ($t) => ($reversed[(int) $t->id] ?? 0) < (int) $t->amount_minor)), $groups));
        }

        $rules = DB::table('recurring_rules')->whereIn('user_id', $userIds)->whereIn('account_id', $accounts->keys())
            ->get(['account_id', 'category_id', 'type', 'amount_minor', 'description'])
            ->groupBy(fn ($r) => $r->account_id.'|'.$r->type);
        $todayDays = self::days($today->toDateString());
        $found = [];

        foreach ($groups as $key => $series) {
            if (count($series) < self::MIN_OCCURRENCES) {
                continue;
            }
            $frequency = $this->frequency($series);
            if ($frequency === null) {
                continue;
            }

            $amounts = array_map(fn ($t) => (int) $t->amount_minor, $series);
            if (min($amounts) <= 0 || max($amounts) > 2 * min($amounts)) {
                continue;
            }

            $last = $series[count($series) - 1];
            if ($todayDays - self::days($last->date) > self::PERIODS[$frequency][1] + 10) {
                continue; // Seri bitmiş (abonelik iptal edilmiş olabilir).
            }

            $recent = array_slice($amounts, -3);
            sort($recent);
            $amount = $recent[intdiv(count($recent), 2)];
            $text = explode('|', $key, 3)[2];

            if ($this->covered($rules[$last->account_id.'|'.$last->type] ?? [], $last, $text, $amount)) {
                continue;
            }

            // Aylık seride ayın en sık görülen günü esas alınır (erken ödenen son kayıt tarihi kaydırmaz).
            $days = array_count_values(array_map(fn ($t) => (int) substr($t->date, 8, 2), $series));
            arsort($days);
            $day = (int) array_key_first($days);
            $lastDate = CarbonImmutable::parse($last->date);
            $next = $this->advance($lastDate, $frequency, $day);
            while ($next->lessThan($today)) {
                $next = $this->advance($next, $frequency, $day);
            }

            $found[(int) $last->user_id][] = [
                'key' => self::key((int) $last->account_id, $last->type, $text),
                'description' => (string) $last->description,
                'account_id' => (int) $last->account_id,
                'account' => (string) $accounts[$last->account_id],
                'category_id' => (int) $last->category_id,
                'category' => '',
                'type' => $last->type,
                'amount_minor' => $amount,
                'currency' => $last->currency,
                'amount_varies' => max($amounts) - min($amounts) > intdiv($amount, 10),
                'frequency' => $frequency,
                'occurrences' => count($series),
                'last_date' => $last->date,
                'next_date' => $next->toDateString(),
            ];
        }
        if ($found === []) {
            return [];
        }

        // Kategori adları yalnızca bulunan seriler için, tek sorguda.
        $names = DB::table('categories')->whereIn('id', array_unique(array_merge(...array_map(
            fn (array $list) => array_column($list, 'category_id'), array_values($found),
        ))))->pluck('name', 'id');

        // Giderler önce, aylık yüke göre büyükten küçüğe.
        $monthly = fn (array $s) => $s['frequency'] === 'weekly' ? intdiv($s['amount_minor'] * 52, 12) : $s['amount_minor'];
        foreach ($found as &$list) {
            foreach ($list as &$s) {
                $s['category'] = (string) ($names[$s['category_id']] ?? '');
            }
            unset($s);
            usort($list, fn ($a, $b) => [$a['type'] !== 'expense', -$monthly($a)] <=> [$b['type'] !== 'expense', -$monthly($b)]);
        }
        unset($list);

        return $found;
    }

    /**
     * Yılda bir yinelenen giderler (alan adı, sigorta, yıllık üyelik): aynı hesapta aynı
     * açıklamayla, aralarında bir yıl olan iki ya da üç kayıt. Zam için üç kata kadar artış kabul edilir.
     *
     * @return list<array{key: string, description: string, account_id: int, account: string, category_id: int, category: string, type: string, amount_minor: int, currency: string, amount_varies: bool, frequency: string, occurrences: int, last_date: string, next_date: string}>
     */
    public function yearly(int $userId, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        [$min, $max] = self::YEARLY;
        $accounts = DB::table('accounts')->where('user_id', $userId)->whereNull('archived_at')->pluck('name', 'id');
        $own = fn () => Transaction::standing(DB::table('transactions'))->where('user_id', $userId)->where('type', 'expense')->whereIn('account_id', $accounts->keys())
            ->whereBetween('date', [$today->subDays(3 * $max)->toDateString(), $today->toDateString()]);
        // Yalnızca aday serilerin kayıtları okunur; aynı açıklamanın başka hesaptaki yüzlerce kaydı değil.
        $ids = $own()->whereNotNull('description')->where('description', '!=', '')
            ->groupBy('account_id', 'description')
            ->havingRaw('COUNT(*) BETWEEN 2 AND 3 AND MIN(date) <= ? AND MAX(date) >= ?', [$today->subDays($min)->toDateString(), $today->subDays($max)->toDateString()])
            ->selectRaw('COUNT(*) as n, MIN(id) as first_id, MAX(id) as last_id, SUM(id) as id_sum')->get()
            // Üç kayıtta ortadaki kimlik toplamdan bulunur; GROUP_CONCAT bütün geçmişi sıralatıyordu.
            ->flatMap(fn (object $r) => [(int) $r->first_id, (int) $r->last_id, ...((int) $r->n === 3 ? [(int) $r->id_sum - (int) $r->first_id - (int) $r->last_id] : [])])->all();
        if ($ids === []) {
            return [];
        }
        $groups = DB::table('transactions')->whereIntegerInRaw('id', $ids)->orderBy('date')->orderBy('id')
            ->get(['account_id', 'category_id', 'type', 'amount_minor', 'currency', 'date', 'description', 'recurring_rule_id', 'installment_plan_id', 'loan_id'])
            ->groupBy(fn ($t) => $t->account_id.'|'.CategorySuggester::normalize($t->description));
        $rules = DB::table('recurring_rules')->where('user_id', $userId)->where('type', 'expense')->get(['account_id', 'category_id', 'amount_minor', 'description'])->groupBy('account_id');
        $categories = DB::table('categories')->whereIn('id', $groups->flatten(1)->pluck('category_id')->unique())->pluck('name', 'id');

        $found = [];
        foreach ($groups as $key => $series) {
            $last = $series->last();
            $text = explode('|', (string) $key, 2)[1];
            $amounts = $series->map(fn ($t) => (int) $t->amount_minor)->all();
            if ($text === '' || count($series) < 2 || min($amounts) <= 0 || max($amounts) > 3 * min($amounts)
                || $series->contains(fn ($t) => $t->recurring_rule_id !== null || $t->installment_plan_id !== null || $t->loan_id !== null)
                || $series->sliding(2)->contains(function ($pair) use ($min, $max) {
                    $gap = self::days($pair->last()->date) - self::days($pair->first()->date);

                    return $gap < $min || $gap > $max;
                })
                || $this->covered($rules[$last->account_id] ?? [], $last, $text, (int) $last->amount_minor)) {
                continue;
            }
            $next = CarbonImmutable::parse($last->date)->addYearNoOverflow();
            $found[] = [
                'key' => self::key((int) $last->account_id, 'expense', $text), 'description' => (string) $last->description,
                'account_id' => (int) $last->account_id, 'account' => (string) $accounts[$last->account_id],
                'category_id' => (int) $last->category_id, 'category' => (string) ($categories[$last->category_id] ?? ''),
                'type' => 'expense', 'amount_minor' => (int) $last->amount_minor, 'currency' => $last->currency, 'amount_varies' => false,
                'frequency' => 'yearly', 'occurrences' => count($series), 'last_date' => $last->date,
                'next_date' => ($next->lessThan($today) ? $today : $next)->toDateString(),
            ];
        }

        return $found;
    }

    /** "Y-m-d" → 1970'ten bu yana gün (saat dilimsiz). */
    private static function days(string $date): int
    {
        return intdiv((int) strtotime($date.' 00:00:00 UTC'), 86400);
    }

    /** Serinin kalıcı kimliği: hesap, tür ve normalleştirilmiş açıklama. */
    public static function key(int $accountId, string $type, string $normalizedText): string
    {
        return substr(sha1("{$accountId}|{$type}|{$normalizedText}"), 0, 16);
    }

    /** @param  list<\stdClass>  $series */
    private function frequency(array $series): ?string
    {
        $gaps = [];
        for ($i = 1; $i < count($series); $i++) {
            $gaps[] = self::days($series[$i]->date) - self::days($series[$i - 1]->date);
        }
        sort($gaps);
        $median = $gaps[intdiv(count($gaps), 2)];

        foreach (self::PERIODS as $frequency => [$min, $max, $slack]) {
            if ($median >= $min && $median <= $max && $gaps[0] >= $min - $slack && $gaps[count($gaps) - 1] <= $max + $slack) {
                return $frequency;
            }
        }

        return null;
    }

    /** @param  iterable<\stdClass>  $rules  Aynı hesap ve türdeki kurallar. */
    private function covered(iterable $rules, \stdClass $last, string $text, int $amount): bool
    {
        foreach ($rules as $rule) {
            if (CategorySuggester::normalize($rule->description) === $text) {
                return true;
            }
            if ((int) $rule->category_id === (int) $last->category_id && abs((int) $rule->amount_minor - $amount) <= intdiv($amount, 5)) {
                return true;
            }
        }

        return false;
    }

    private function advance(CarbonImmutable $date, string $frequency, int $day): CarbonImmutable
    {
        if ($frequency === 'weekly') {
            return $date->addWeek();
        }
        $month = $date->startOfMonth()->addMonthNoOverflow();

        return $month->day(min($day, $month->daysInMonth));
    }
}
