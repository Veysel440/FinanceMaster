<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Services\Planning\PlannedItems;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Proje bütçesi (ADR 0068): süreli projede bütün proje, süren projede içinde bulunulan takvim ayı.
 *
 *   kalan      = bütçe − harcanan (gider eksi iade)
 *   günlük pay = (kalan − yaklaşan düzenli ödemeler) / bugün dahil kalan gün
 *
 * Yalnızca bütçenin para birimindeki işlemler sayılır; dönüşüm yapılmaz.
 */
final class ProjectBudgets
{
    public function __construct(private PlannedItems $planned) {}

    /**
     * Bütçesi olan projeler; bitmiş süren projenin "bu ayı" olmadığından o girmez.
     *
     * @param  Collection<int, Project>  $projects  Aynı kullanıcının.
     * @return array<int, array{currency: string, monthly: bool, budget: int, spent: int, remaining: int, percent: int, upcoming: int, days: int|null, daily: int|null}>
     */
    public function of(int $userId, Collection $projects, CarbonImmutable $today): array
    {
        $projects = $projects->filter(fn (Project $p) => $p->budget_minor !== null && ! ($p->isOngoing() && $p->isFinished()));
        if ($projects->isEmpty()) {
            return [];
        }
        $spent = self::spent($projects, $today);
        $ends = $projects->mapWithKeys(fn (Project $p) => [$p->id => self::lastDay($p, $today)])->all();
        $upcoming = SharedReads::block(fn () => $this->upcoming($userId, $projects, $ends, $today));

        $out = [];
        foreach ($projects as $p) {
            $budget = (int) $p->budget_minor;
            $used = $spent[$p->id] ?? 0;
            $soon = $upcoming[$p->id] ?? 0;
            $days = self::daysLeft($p, $ends[$p->id], $today);
            $free = $budget - $used - $soon;
            $out[$p->id] = [
                'currency' => (string) $p->budget_currency,
                'monthly' => $p->isOngoing(),
                'budget' => $budget,
                'spent' => $used,
                'remaining' => $budget - $used,
                'percent' => self::percent($used, $budget),
                'upcoming' => $soon,
                'days' => $days,
                'daily' => $days === null ? null : max(0, intdiv($free, $days)),
            ];
        }

        return $out;
    }

    /** Dolan yüzde, aşağı yuvarlanır; iadeler gideri geçse de sıfırın altına inmez. */
    public static function percent(int $spent, int $budget): int
    {
        return max(0, intdiv($spent * 100, max(1, $budget)));
    }

    /**
     * Bütçe dönemindeki net gider, tek sorguyla.
     *
     * @param  Collection<int, Project>  $projects
     * @return array<int, int> Proje => alt birim.
     */
    public static function spent(Collection $projects, CarbonImmutable $today): array
    {
        return Transaction::query()->toBase()
            ->join('projects', 'projects.id', '=', 'transactions.project_id')
            ->whereIn('transactions.project_id', $projects->pluck('id'))
            ->whereColumn('transactions.currency', 'projects.budget_currency')
            ->where(fn ($q) => $q->where('projects.kind', Project::LIMITED)
                ->orWhereBetween('transactions.date', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()]))
            ->groupBy('transactions.project_id')
            ->selectRaw("transactions.project_id, SUM(CASE WHEN transactions.type = 'income' THEN -transactions.amount_minor ELSE transactions.amount_minor END) as total")
            ->pluck('total', 'project_id')->map(fn ($total) => (int) $total)->all();
    }

    /** Bütçe döneminin son günü; bitişi yazılmamış süreli projede yoktur. */
    private static function lastDay(Project $project, CarbonImmutable $today): ?string
    {
        $end = $project->ends_on?->toDateString();
        $month = $today->endOfMonth()->toDateString();

        return $project->isOngoing() ? min($month, $end ?? $month) : $end;
    }

    /** Bugün dahil kalan gün; proje başlamadıysa bütün günleri. Dönem bittiyse ya da sonu yoksa null. */
    private static function daysLeft(Project $project, ?string $end, CarbonImmutable $today): ?int
    {
        $from = max($today->toDateString(), $project->starts_on?->toDateString() ?? '');

        return $end === null || $end < $from ? null : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($end)) + 1;
    }

    /**
     * Projeye bağlı, dönemde henüz yazılmamış düzenli giderler ve tutarı beklenen faturalar.
     *
     * @param  Collection<int, Project>  $projects
     * @param  array<int, string|null>  $ends
     * @return array<int, int>
     */
    private function upcoming(int $userId, Collection $projects, array $ends, CarbonImmutable $today): array
    {
        $rules = RecurringRule::allOf($userId)->whereNotNull('project_id')->groupBy('project_id');
        $month = $today->startOfMonth()->toDateString();
        $sums = [];
        foreach ($projects as $project) {
            $end = $ends[$project->id];
            if (! $rules->has($project->id) || $end === null || $end < $today->toDateString()) {
                continue;
            }
            // Takvimin 400 tekrar sınırı burada yoktur: uzun projede eksik toplam, günlük payı yüksek gösterirdi.
            foreach ($this->planned->recurring($userId, CarbonImmutable::parse($end, $today->getTimezone()), $rules[$project->id]->modelKeys(), PHP_INT_MAX) as $item) {
                $date = $item['date']->toDateString();
                if ($item['type'] === 'expense' && $item['currency'] === $project->budget_currency
                    && Project::idFor($project, $date) !== null && ! ($project->isOngoing() && $date < $month)) {
                    $sums[$project->id] = ($sums[$project->id] ?? 0) + $item['amount_minor'];
                }
            }
        }

        return $sums;
    }
}
