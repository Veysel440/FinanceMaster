<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\Transaction;
use App\Services\Splits\SplitMoves;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * Bir projenin maliyeti (ADR 0066): gider eksi iade, para birimi başına.
 *
 * Süreli projede günlük, süren projede aylık ortalama verilir. Aylık ortalamaya
 * içinde bulunulan ay girmez: yarım ay ortalamayı düşük gösterirdi.
 */
final class ProjectReport
{
    /** Gösterilen ve ortalaması alınan en çok ay. */
    private const MONTHS = 12;

    /**
     * @return array<string, array{spent: int, refunded: int, net: int, count: int, categories: list<array{id: int, name: string, minor: int}>, days: int|null, daily: int|null, months: list<array{month: string, minor: int}>, averaged: int, monthly: int|null}>
     */
    public static function of(Project $project): array
    {
        $rows = Transaction::where('project_id', $project->id)->where('user_id', $project->user_id)->toBase()
            ->groupBy('currency', 'type', 'month')->orderBy('currency')
            ->selectRaw("currency, type, DATE_FORMAT(date, '%Y-%m') as month, SUM(amount_minor) as total, COUNT(*) as items")->get();
        $categories = self::categories($project);
        $today = BusinessDate::today();
        $days = self::days($project, $today);

        $report = [];
        foreach ($rows->groupBy('currency') as $currency => $own) {
            $spent = (int) $own->where('type', 'expense')->sum('total');
            $refunded = (int) $own->where('type', 'income')->sum('total');
            $byMonth = [];
            foreach ($own as $row) {
                $byMonth[$row->month] = ($byMonth[$row->month] ?? 0) + ($row->type === 'income' ? -1 : 1) * (int) $row->total;
            }
            $report[(string) $currency] = [
                'spent' => $spent,
                'refunded' => $refunded,
                'net' => $spent - $refunded,
                'count' => (int) $own->sum('items'),
                'categories' => $categories[$currency] ?? [],
                'days' => $days,
                'daily' => $days === null ? null : intdiv($spent - $refunded, $days),
                ...self::months($project, $byMonth, $today),
            ];
        }

        return $report;
    }

    /** Süreli projede bugüne kadar geçen gün; başlangıcı yoksa ya da başlamadıysa null. */
    private static function days(Project $project, CarbonImmutable $today): ?int
    {
        if ($project->isOngoing() || $project->starts_on === null) {
            return null;
        }
        $start = CarbonImmutable::parse($project->starts_on->toDateString());
        $end = CarbonImmutable::parse(min($today->toDateString(), $project->ends_on?->toDateString() ?? $today->toDateString()));

        return $end < $start ? null : (int) $start->diffInDays($end) + 1;
    }

    /**
     * @param  non-empty-array<string, int>  $byMonth  "Y-m" => net.
     * @return array{months: list<array{month: string, minor: int}>, averaged: int, monthly: int|null}
     */
    private static function months(Project $project, array $byMonth, CarbonImmutable $today): array
    {
        if (! $project->isOngoing()) {
            return ['months' => [], 'averaged' => 0, 'monthly' => null];
        }
        $current = $today->format('Y-m');
        $first = min(array_keys($byMonth));
        $first = $project->starts_on === null ? $first : min($first, $project->starts_on->format('Y-m'));
        $last = $project->ends_on === null ? $current : min($current, $project->ends_on->format('Y-m'));

        $shown = self::window($byMonth, $first, $last);
        // Bitmiş aylar: içinde bulunulan ay hariç.
        $full = self::window($byMonth, $first, min($last, $today->startOfMonth()->subMonth()->format('Y-m')));

        return [
            'months' => $shown,
            'averaged' => count($full),
            'monthly' => $full === [] ? null : intdiv((int) array_sum(array_column($full, 'minor')), count($full)),
        ];
    }

    /**
     * $last ile biten, $first'ten önceye gitmeyen en çok 12 ay; boş ay sıfırdır.
     *
     * @param  array<string, int>  $byMonth
     * @return list<array{month: string, minor: int}>
     */
    private static function window(array $byMonth, string $first, string $last): array
    {
        $months = [];
        $month = CarbonImmutable::parse($last.'-01');
        while (count($months) < self::MONTHS && ($key = $month->format('Y-m')) >= $first) {
            array_unshift($months, ['month' => $key, 'minor' => $byMonth[$key] ?? 0]);
            $month = $month->subMonth();
        }

        return $months;
    }

    /** @return array<string, list<array{id: int, name: string, minor: int}>> Para birimi => kategoriler; bölünmüş işlemin payları kendi kategorisinde. */
    private static function categories(Project $project): array
    {
        $rows = Transaction::where('transactions.project_id', $project->id)->where('transactions.user_id', $project->user_id)->toBase()
            ->join('categories', 'categories.id', '=', 'transactions.category_id')
            ->groupBy('transactions.currency', 'transactions.type', 'transactions.category_id', 'categories.name')
            ->selectRaw('transactions.currency, transactions.type, transactions.category_id, categories.name as category_name, SUM(transactions.amount_minor) as total')->get()
            ->concat(SplitMoves::rows((int) $project->user_id, fn ($q) => $q->where('transactions.project_id', $project->id)
                ->groupBy('transactions.currency', 'transactions.type')->addSelect('transactions.currency', 'transactions.type')));

        $sums = [];
        foreach ($rows as $row) {
            $id = (int) $row->category_id;
            $sums[$row->currency][$id] ??= ['id' => $id, 'name' => '', 'minor' => 0];
            $sums[$row->currency][$id]['minor'] += ($row->type === 'income' ? -1 : 1) * (int) $row->total;
            // Bölme düzeltmesinin eksi satırında ad yoktur; aynı kategorinin kendi satırında vardır.
            $sums[$row->currency][$id]['name'] = $row->category_name ?? $sums[$row->currency][$id]['name'];
        }

        return array_map(function (array $list) {
            $list = array_values(array_filter($list, fn (array $c) => $c['minor'] !== 0));
            usort($list, fn (array $a, array $b) => [$b['minor'], $a['name']] <=> [$a['minor'], $b['name']]);

            return $list;
        }, $sums);
    }
}
