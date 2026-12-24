<?php

namespace App\Services\Projects;

use App\Models\Project;
use App\Notifications\ProjectBudgetNotification;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\DB;

/**
 * Bütçesi dolan proje için uygulama içi uyarı (ADR 0068). İşlem elle, ekstreden, SMS'ten ya da
 * toplu bağlamayla gelebilir; bu yüzden yazma yollarına değil toplama bakan bir tarama yapılır.
 *
 * Her eşik bir kez uyarır: süreli projede bir kez, süren projede her ay bir kez. Hak ile bildirim
 * aynı veritabanı işlemindedir; aynı anda iki tarama çalışsa da ikincisi yazamaz.
 */
final class ProjectBudgetAlerts
{
    public const WARNING = 80;

    public const EXCEEDED = 100;

    public function scan(): int
    {
        $today = BusinessDate::today();
        $month = $today->format('Y-m');
        $sent = 0;
        Project::with('user')->whereNotNull('budget_minor')
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhere('ends_on', '>=', $today->toDateString()))
            // Aşım uyarısını almış olanın bu dönemde söyleyeceği yeni bir şey yoktur.
            ->where(fn ($q) => $q->where('budget_alert_level', '<', self::EXCEEDED)
                ->orWhere(fn ($q) => $q->where('kind', Project::ONGOING)->where('budget_alert_month', '<>', $month)))
            ->whereHas('user', fn ($q) => $q->where('is_demo', false)->whereNull('deletion_scheduled_at'))
            ->chunkById(500, function ($projects) use ($today, $month, &$sent) {
                $spent = ProjectBudgets::spent($projects, $today);
                foreach ($projects as $project) {
                    $sent += $this->alert($project, $spent[$project->id] ?? 0, $project->isOngoing() ? $month : null) ? 1 : 0;
                }
            });

        return $sent;
    }

    private function alert(Project $project, int $spent, ?string $month): bool
    {
        $budget = (int) $project->budget_minor;
        $level = match (true) {
            $spent > $budget => self::EXCEEDED,
            ProjectBudgets::percent($spent, $budget) >= self::WARNING => self::WARNING,
            default => 0,
        };
        if ($level === 0) {
            return false;
        }

        return DB::transaction(function () use ($project, $spent, $month, $level) {
            // Bütçe bu arada değiştiyse eski tutarla uyarılmaz; sonraki tarama bakar.
            $claimed = DB::table('projects')->where('id', $project->id)->where('kind', $project->kind)
                ->where('budget_minor', $project->budget_minor)->where('budget_currency', $project->budget_currency)
                ->where(fn ($q) => $q->where('budget_alert_level', '<', $level)->orWhereRaw('NOT (budget_alert_month <=> ?)', [$month]))
                ->update(['budget_alert_level' => $level, 'budget_alert_month' => $month]);
            if ($claimed === 0) {
                return false;
            }
            $project->user->notify(new ProjectBudgetNotification($project, $spent));

            return true;
        });
    }
}
