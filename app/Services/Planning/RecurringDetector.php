<?php

namespace App\Services\Planning;

use App\Models\Account;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Services\Categorization\CategorySuggester;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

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
 * Aynı hesapta aynı açıklamalı ya da aynı kategoride benzer tutarlı bir kural
 * zaten varsa öneri yapılmaz.
 */
class RecurringDetector
{
    public const LOOKBACK_DAYS = 200;

    public const MIN_OCCURRENCES = 3;

    /** Sıklık => [en kısa aralık, en uzun aralık, tek seferlik sapma payı] (gün). */
    private const PERIODS = ['weekly' => [6, 8, 2], 'monthly' => [26, 35, 9]];

    /**
     * @return list<array{key: string, description: string, account_id: int, account: string, category_id: int, category: string, type: string, amount_minor: int, currency: string, amount_varies: bool, frequency: string, occurrences: int, last_date: string, next_date: string}>
     */
    public function detect(int $userId, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $accounts = Account::where('user_id', $userId)->active()->get()->keyBy('id');

        $groups = [];
        Transaction::with('category')
            ->where('user_id', $userId)
            ->whereNull('recurring_rule_id')
            // Taksitler zaten planlı: düzenli ödeme önerisi olarak tekrar sunulmaz.
            ->whereNull('installment_plan_id')
            ->whereNotNull('description')
            ->whereIn('account_id', $accounts->keys())
            ->whereBetween('date', [$today->subDays(self::LOOKBACK_DAYS)->toDateString(), $today->toDateString()])
            ->orderBy('date')->orderBy('id')
            ->get()
            ->each(function (Transaction $t) use (&$groups) {
                $text = CategorySuggester::normalize($t->description);
                if ($text !== '') {
                    $groups["{$t->account_id}|{$t->type}|{$text}"][] = $t;
                }
            });

        $rules = RecurringRule::where('user_id', $userId)->get();
        $found = [];

        foreach ($groups as $key => $series) {
            if (count($series) < self::MIN_OCCURRENCES) {
                continue;
            }
            $frequency = $this->frequency($series);
            if ($frequency === null) {
                continue;
            }

            $amounts = array_map(fn (Transaction $t) => $t->amount->minor, $series);
            if (min($amounts) <= 0 || max($amounts) > 2 * min($amounts)) {
                continue;
            }

            $last = $series[count($series) - 1];
            $lastDate = CarbonImmutable::parse($last->date->format('Y-m-d'));
            if ($lastDate->diffInDays($today) > self::PERIODS[$frequency][1] + 10) {
                continue; // Seri bitmiş (abonelik iptal edilmiş olabilir).
            }

            $recent = array_slice($amounts, -3);
            sort($recent);
            $amount = $recent[intdiv(count($recent), 2)];
            $text = explode('|', $key, 3)[2];

            if ($this->covered($rules, $last, $text, $amount)) {
                continue;
            }

            // Aylık seride ayın en sık görülen günü esas alınır (erken ödenen son kayıt tarihi kaydırmaz).
            $days = array_count_values(array_map(fn (Transaction $t) => (int) $t->date->format('j'), $series));
            arsort($days);
            $day = (int) array_key_first($days);
            $next = $this->advance($lastDate, $frequency, $day);
            while ($next->lessThan($today)) {
                $next = $this->advance($next, $frequency, $day);
            }

            $found[] = [
                'key' => substr(sha1($key), 0, 16),
                'description' => (string) $last->description,
                'account_id' => $last->account_id,
                'account' => (string) $accounts[$last->account_id]->name,
                'category_id' => $last->category_id,
                'category' => (string) $last->category?->name,
                'type' => $last->type,
                'amount_minor' => $amount,
                'currency' => $last->currency,
                'amount_varies' => max($amounts) - min($amounts) > intdiv($amount, 10),
                'frequency' => $frequency,
                'occurrences' => count($series),
                'last_date' => $lastDate->toDateString(),
                'next_date' => $next->toDateString(),
            ];
        }

        // Giderler önce, aylık yüke göre büyükten küçüğe.
        $monthly = fn (array $s) => $s['frequency'] === 'weekly' ? intdiv($s['amount_minor'] * 52, 12) : $s['amount_minor'];
        usort($found, fn ($a, $b) => [$a['type'] !== 'expense', -$monthly($a)] <=> [$b['type'] !== 'expense', -$monthly($b)]);

        return $found;
    }

    /** @param  list<Transaction>  $series */
    private function frequency(array $series): ?string
    {
        $gaps = [];
        for ($i = 1; $i < count($series); $i++) {
            $gaps[] = (int) $series[$i - 1]->date->diffInDays($series[$i]->date);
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

    /** @param  iterable<RecurringRule>  $rules */
    private function covered(iterable $rules, Transaction $last, string $text, int $amount): bool
    {
        foreach ($rules as $rule) {
            if ($rule->account_id !== $last->account_id || $rule->type !== $last->type) {
                continue;
            }
            if (CategorySuggester::normalize($rule->description) === $text) {
                return true;
            }
            if ($rule->category_id === $last->category_id && abs($rule->amount->minor - $amount) <= intdiv($amount, 5)) {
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
