<?php

namespace App\Services\Insights;

use App\Models\Transaction;
use App\Services\Splits\SplitMoves;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Dönem raporu, tek para biriminde ve tam sayıyla (kuruş).
 *
 * Eşit süreli kıyas: "bu ay" bugüne kadar sürer; geçen ayın tamamıyla değil,
 * geçen ayın aynı sayıda günüyle kıyaslanır (ayın 10'unda, 1–10 Kasım). Yıl
 * ve hafta da böyle; özel aralık hemen önceki aynı uzunluktaki aralıkla.
 * Böylece ay başında "harcama %70 düştü" gibi yanıltıcı kıyas çıkmaz.
 *
 * Kategori payları en büyük kalan yöntemiyle tam 100 eder. Değişim yüzdesi
 * önceki dönem sıfırsa yoktur (null, "yeni"). Hepsi tek gruplu sorgu
 * (iki dönem birlikte), bir trend sorgusu ve başka birimdeki kayıt sayısı.
 */
final class PeriodReport
{
    public const TREND_MONTHS = 12;

    /**
     * @return array{start: CarbonImmutable, end: CarbonImmutable, prevStart: CarbonImmutable, prevEnd: CarbonImmutable}
     */
    public static function window(string $kind, CarbonImmutable $today, ?CarbonImmutable $from = null, ?CarbonImmutable $to = null): array
    {
        $today = $today->startOfDay();
        if ($kind === 'custom' && $from !== null && $to !== null) {
            $days = (int) $from->diffInDays($to);

            return ['start' => $from, 'end' => $to, 'prevEnd' => $from->subDay(), 'prevStart' => $from->subDays($days + 1)];
        }

        [$start, $prevStart] = match ($kind) {
            'week' => [$today->startOfWeek(CarbonImmutable::MONDAY), $today->startOfWeek(CarbonImmutable::MONDAY)->subWeek()],
            'year' => [$today->startOfYear(), $today->startOfYear()->subYear()],
            default => [$today->startOfMonth(), $today->startOfMonth()->subMonth()],
        };
        $elapsed = (int) $start->diffInDays($today);
        // Önceki dönem aynı gün sayısı kadar; önceki ay daha kısaysa sonunda durur (31 Mart ↔ 28 Şubat).
        $prevCap = match ($kind) {
            'week' => $prevStart->addDays(6),
            'year' => $prevStart->endOfYear()->startOfDay(),
            default => $prevStart->endOfMonth()->startOfDay(),
        };

        return ['start' => $start, 'end' => $today, 'prevStart' => $prevStart, 'prevEnd' => $prevStart->addDays($elapsed)->min($prevCap)];
    }

    /**
     * @param  array{start: CarbonImmutable, end: CarbonImmutable, prevStart: CarbonImmutable, prevEnd: CarbonImmutable}  $w
     * @return array{totals: array{income: int, expense: int, net: int, prevIncome: int, prevExpense: int, prevNet: int, savingRate: int|null}, categories: list<array{id: int|null, name: string, minor: int, prev: int, share: int, change: int|null}>, rising: array<string, mixed>|null, falling: array<string, mixed>|null, trend: list<array{month: CarbonImmutable, income: int, expense: int}>, otherCurrency: int}
     */
    public static function build(int $userId, string $currency, array $w): array
    {
        $cur = $w['start']->toDateString();
        $rows = Transaction::query()
            ->where('transactions.user_id', $userId)
            ->where('transactions.currency', $currency)
            ->whereBetween('transactions.date', [$w['prevStart']->toDateString(), $w['end']->toDateString()])
            ->where(fn ($q) => $q->where('transactions.date', '<=', $w['prevEnd']->toDateString())->orWhere('transactions.date', '>=', $cur))
            ->leftJoin('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('transactions.type', 'transactions.category_id', 'categories.name', 'is_current')
            ->selectRaw('transactions.type, transactions.category_id, categories.name as category_name, CASE WHEN transactions.date >= ? THEN 1 ELSE 0 END as is_current, SUM(transactions.amount_minor) as total', [$cur])
            ->toBase()
            ->get()
            ->concat(SplitMoves::rows($userId, fn ($q) => $q
                ->where('transactions.currency', $currency)
                ->whereBetween('transactions.date', [$w['prevStart']->toDateString(), $w['end']->toDateString()])
                ->where(fn ($d) => $d->where('transactions.date', '<=', $w['prevEnd']->toDateString())->orWhere('transactions.date', '>=', $cur))
                ->groupBy('transactions.type', 'is_current')
                ->selectRaw('transactions.type, CASE WHEN transactions.date >= ? THEN 1 ELSE 0 END as is_current', [$cur])));

        $t = ['income' => 0, 'expense' => 0, 'prevIncome' => 0, 'prevExpense' => 0];
        $cats = [];
        foreach ($rows as $r) {
            $isCur = (int) $r->is_current === 1;
            $total = (int) $r->total;
            $key = ($isCur ? '' : 'prev').($r->type === 'income' ? 'Income' : 'Expense');
            $t[lcfirst($key)] += $total;
            if ($r->type !== 'expense') {
                continue;
            }
            $id = $r->category_id === null ? null : (int) $r->category_id;
            $k = (string) $id;
            $cats[$k] ??= ['id' => $id, 'name' => (string) ($r->category_name ?? ''), 'minor' => 0, 'prev' => 0];
            $cats[$k][$isCur ? 'minor' : 'prev'] += $total;
        }

        $current = array_values(array_filter($cats, fn ($c) => $c['minor'] > 0));
        usort($current, fn ($a, $b) => $b['minor'] <=> $a['minor'] ?: strcmp($a['name'], $b['name']));
        $shares = self::shares(array_column($current, 'minor'));
        foreach ($current as $i => &$c) {
            $c['share'] = $shares[$i];
            $c['change'] = self::change($c['minor'], $c['prev']);
        }
        unset($c);

        $rising = null;
        $falling = null;
        foreach ($cats as $c) {
            $delta = $c['minor'] - $c['prev'];
            if ($delta > 0 && ($rising === null || $delta > $rising['delta'])) {
                $rising = $c + ['delta' => $delta];
            }
            if ($delta < 0 && ($falling === null || $delta < $falling['delta'])) {
                $falling = $c + ['delta' => $delta];
            }
        }

        $net = $t['income'] - $t['expense'];

        return [
            'totals' => [
                'income' => $t['income'], 'expense' => $t['expense'], 'net' => $net,
                'prevIncome' => $t['prevIncome'], 'prevExpense' => $t['prevExpense'], 'prevNet' => $t['prevIncome'] - $t['prevExpense'],
                // Tasarruf oranı aşağı yuvarlanır; gelir yoksa tanımsız.
                'savingRate' => $t['income'] > 0 ? intdiv($net * 100, $t['income']) : null,
            ],
            'categories' => $current,
            'rising' => $rising,
            'falling' => $falling,
            'trend' => self::trend($userId, $currency, $w['end']),
            'otherCurrency' => Transaction::where('user_id', $userId)->where('currency', '!=', $currency)
                ->whereBetween('date', [$cur, $w['end']->toDateString()])->count(),
        ];
    }

    /** Değişim yüzdesi (sıfıra doğru yuvarlanır); önceki sıfırsa null. */
    public static function change(int $now, int $before): ?int
    {
        return $before === 0 ? null : intdiv(($now - $before) * 100, $before);
    }

    /**
     * En büyük kalan yöntemiyle yüzdeler; toplam tam 100 (boşsa boş).
     *
     * @param  list<int>  $values
     * @return list<int>
     */
    public static function shares(array $values): array
    {
        $sum = array_sum($values);
        if ($sum <= 0) {
            return array_fill(0, count($values), 0);
        }
        $out = [];
        $rest = [];
        foreach ($values as $i => $v) {
            $out[$i] = intdiv($v * 100, $sum);
            $rest[$i] = ($v * 100) % $sum;
        }
        $missing = 100 - array_sum($out);
        arsort($rest);
        foreach (array_keys($rest) as $i) {
            if ($missing-- <= 0) {
                break;
            }
            $out[$i]++;
        }

        return $out;
    }

    /** @return list<array{month: CarbonImmutable, income: int, expense: int}> */
    private static function trend(int $userId, string $currency, CarbonImmutable $end): array
    {
        $first = $end->startOfMonth()->subMonths(self::TREND_MONTHS - 1);
        $ym = match (DB::connection()->getDriverName()) {
            'sqlite' => "strftime('%Y-%m', date)",
            'pgsql' => "TO_CHAR(date, 'YYYY-MM')",
            default => "DATE_FORMAT(date, '%Y-%m')",
        };
        $rows = Transaction::where('user_id', $userId)
            ->where('currency', $currency)
            ->whereBetween('date', [$first->toDateString(), $end->endOfMonth()->toDateString()])
            ->selectRaw($ym.' as ym')
            ->selectRaw("SUM(CASE WHEN type = 'income' THEN amount_minor ELSE 0 END) as income")
            ->selectRaw("SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE 0 END) as expense")
            ->groupBy('ym')
            ->toBase()
            ->get()
            ->keyBy('ym');

        $series = [];
        for ($i = 0; $i < self::TREND_MONTHS; $i++) {
            $m = $first->addMonths($i);
            $row = $rows->get($m->format('Y-m'));
            $series[] = ['month' => $m, 'income' => (int) ($row->income ?? 0), 'expense' => (int) ($row->expense ?? 0)];
        }

        return $series;
    }
}
