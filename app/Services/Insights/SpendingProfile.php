<?php

namespace App\Services\Insights;

use App\Domain\Expense\ExpenseClass;
use App\Services\Categorization\ExpenseClasses;
use App\Services\Splits\SplitMoves;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Gelir, gider ve gider sınıflarının ortak özeti (ADR 0058); harcama planı, acil
 * durum fonu, finansal sağlık ve içgörüler aynı sayıları buradan alır.
 *
 * Tüketim yalnızca gider işlemleridir. Kendi hesapları arasındaki transfer,
 * yatırım alımı ve kredi anaparası tüketim değildir; anapara nakit yükümlülüğü
 * olarak ayrı alanda durur. Sınıf sırası: işlemdeki seçim, kategorinin seçimi,
 * yoksa "sınıflandırılmamış". Bölünen pay kendi kategorisinin sınıfını alır.
 *
 * @phpstan-type Bucket array{income: int, expense: int, principal: int, interest: int, mandatory_interest: int, unclassified_interest: int, classes: array<string, int>, categories: array<int, int>}
 */
final class SpendingProfile
{
    public function __construct(private ExpenseClasses $classes) {}

    /**
     * Ay başına toplamlar; hareketsiz ay da sıfırlarla vardır (kayıt başlamadan
     * önceki aylar için firstMonth'a bakılır).
     *
     * @return array<string, Bucket> 'YYYY-MM' => özet, eskiden yeniye
     */
    public function months(int $userId, string $currency, CarbonImmutable $first, CarbonImmutable $last): array
    {
        $months = [];
        for ($m = $first->startOfMonth(); $m <= $last; $m = $m->addMonth()) {
            $months[$m->format('Y-m')] = $this->emptyBucket();
        }

        return $this->fill($months, $userId, $currency, $first, $last, fn (string $column) => "SUBSTR({$column}, 1, 7)", $this->classes->chosen($userId));
    }

    /**
     * Kayıt bulunan aylar: hareketsiz ay ortalamaya sıfır olarak girmez. Kredi taksidi
     * kendiliğinden yazılır; tek başına o ayın gelir ve giderinin kaydedildiğini göstermez.
     *
     * @param  array<string, Bucket>  $months
     * @return array<string, Bucket>
     */
    public static function recorded(array $months): array
    {
        return array_filter($months, fn (array $b) => $b['income'] !== 0 || $b['expense'] !== $b['interest']);
    }

    /**
     * İki eşit dönem yan yana.
     *
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, prevStart: CarbonImmutable, prevEnd: CarbonImmutable}  $w
     * @param  array<int, string>|null  $chosen  Kaydedilmemiş seçimlerle önizleme; null ise kayıtlılar.
     * @return array{current: Bucket, previous: Bucket}
     */
    public function compare(int $userId, string $currency, array $w, ?array $chosen = null): array
    {
        $start = $w['start']->toDateString();
        $buckets = $this->fill(['current' => $this->emptyBucket(), 'previous' => $this->emptyBucket()], $userId, $currency, $w['prevStart'], $w['end'],
            fn (string $column) => "CASE WHEN {$column} >= '{$start}' THEN 'current' WHEN {$column} <= '{$w['prevEnd']->toDateString()}' THEN 'previous' ELSE 'between' END",
            $chosen ?? $this->classes->chosen($userId));

        return ['current' => $buckets['current'], 'previous' => $buckets['previous']];
    }

    /**
     * Zorunlu, isteğe bağlı, sabit, değişken ve sınıflandırılmamış toplamları;
     * giderdeki payı, gelire oranı ve önceki döneme göre değişimi.
     *
     * @param  array{current: Bucket, previous: Bucket}  $compared
     * @return array<string, array{minor: int, previous: int, share: int|null, of_income: int|null, change: int|null}>
     */
    public static function groups(array $compared): array
    {
        ['current' => $now, 'previous' => $before] = $compared;
        $sum = fn (array $bucket, callable $test) => array_sum(array_map(fn (ExpenseClass $c) => $test($c) ? $bucket['classes'][$c->value] : 0, ExpenseClass::cases()));
        $row = fn (int $minor, int $previous) => [
            'minor' => $minor, 'previous' => $previous,
            'share' => $now['expense'] > 0 ? max(0, min(100, intdiv($minor * 100, $now['expense']))) : null,
            'of_income' => $now['income'] > 0 ? max(0, intdiv($minor * 100, $now['income'])) : null,
            'change' => PeriodReport::change($minor, $previous),
        ];
        $groups = [];
        foreach ([
            'mandatory' => fn (ExpenseClass $c) => $c->isMandatory(), 'optional' => fn (ExpenseClass $c) => ! $c->isMandatory(),
            'fixed' => fn (ExpenseClass $c) => $c->isFixed(), 'variable' => fn (ExpenseClass $c) => ! $c->isFixed(),
        ] as $key => $test) {
            $groups[$key] = $row($sum($now, $test), $sum($before, $test));
        }
        $groups[ExpenseClass::UNCLASSIFIED] = $row($now['classes'][ExpenseClass::UNCLASSIFIED], $before['classes'][ExpenseClass::UNCLASSIFIED]);

        return $groups;
    }

    /** @param  Bucket  $bucket */
    public static function mandatory(array $bucket): int
    {
        return $bucket['classes'][ExpenseClass::MandatoryFixed->value] + $bucket['classes'][ExpenseClass::MandatoryVariable->value];
    }

    /**
     * Zorunlu yaşam gideri: kredi faizi hariç (kredi taksiti ayrıca sayılır).
     *
     * @param  Bucket  $bucket
     */
    public static function living(array $bucket): int
    {
        return self::mandatory($bucket) - $bucket['mandatory_interest'];
    }

    /** @return Bucket */
    private function emptyBucket(): array
    {
        return ['income' => 0, 'expense' => 0, 'principal' => 0, 'interest' => 0, 'mandatory_interest' => 0, 'unclassified_interest' => 0, 'classes' => array_fill_keys([...ExpenseClass::values(), ExpenseClass::UNCLASSIFIED], 0), 'categories' => []];
    }

    /**
     * @template TKey of string
     *
     * @param  array<TKey, Bucket>  $buckets
     * @param  callable(string): string  $bucketSql  Tarih sütunundan dönem anahtarı üreten SQL.
     * @param  array<int, string>  $chosen
     * @return array<TKey, Bucket>
     */
    private function fill(array $buckets, int $userId, string $currency, CarbonImmutable $from, CarbonImmutable $to, callable $bucketSql, array $chosen): array
    {
        $range = [$from->toDateString(), $to->toDateString()];
        $bucket = $bucketSql('transactions.date').' as bucket';
        $rows = DB::table('transactions')->where('user_id', $userId)->where('currency', $currency)->whereBetween('date', $range)
            ->groupBy('bucket', 'type', 'category_id', 'expense_class', 'is_loan')
            ->selectRaw($bucket.', type, category_id, expense_class, loan_id IS NOT NULL as is_loan, SUM(amount_minor) as total')
            ->get()
            ->concat(SplitMoves::rows($userId, fn ($q) => $q->where('transactions.currency', $currency)->whereBetween('transactions.date', $range)
                ->groupBy('bucket', 'transactions.type', 'transactions.expense_class')
                ->selectRaw($bucket.', transactions.type, transactions.expense_class')));

        foreach ($rows as $r) {
            if (! isset($buckets[$r->bucket])) {
                continue;
            }
            $total = (int) $r->total;
            if ($r->type === 'income') {
                $buckets[$r->bucket]['income'] += $total;

                continue;
            }
            $category = (int) $r->category_id;
            // İşlemdeki seçim yalnızca ana kategoride kalan pay içindir.
            $own = ! isset($r->from_id) || (int) $r->from_id === $category;
            $class = ($own ? $r->expense_class : null) ?? $chosen[$category] ?? ExpenseClass::UNCLASSIFIED;
            $buckets[$r->bucket]['expense'] += $total;
            $buckets[$r->bucket]['classes'][$class] += $total;
            // Krediye bağlı gider işlemi taksidin faiz payıdır.
            if ($r->is_loan ?? false) {
                $buckets[$r->bucket]['interest'] += $total;
                $buckets[$r->bucket]['mandatory_interest'] += ExpenseClass::tryFrom($class)?->isMandatory() ? $total : 0;
                $buckets[$r->bucket]['unclassified_interest'] += $class === ExpenseClass::UNCLASSIFIED ? $total : 0;
            }
            $buckets[$r->bucket]['categories'][$category] = ($buckets[$r->bucket]['categories'][$category] ?? 0) + $total;
        }

        $principal = DB::table('loan_payments')->join('loans', 'loans.id', '=', 'loan_payments.loan_id')
            ->where('loans.user_id', $userId)->where('loans.currency', $currency)->whereBetween('loan_payments.paid_on', $range)
            ->groupBy('bucket')->selectRaw($bucketSql('loan_payments.paid_on').' as bucket, SUM(loan_payments.principal_minor) as total')->get();
        foreach ($principal as $r) {
            if (isset($buckets[$r->bucket])) {
                $buckets[$r->bucket]['principal'] += (int) $r->total;
            }
        }

        return $buckets;
    }
}
