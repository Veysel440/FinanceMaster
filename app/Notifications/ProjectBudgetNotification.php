<?php

namespace App\Notifications;

use App\Models\Project;
use App\Services\Planning\PaymentReminders;
use App\Services\Projects\ProjectBudgets;
use Illuminate\Notifications\Notification;

/** Proje bütçesi doluyor ya da aşıldı; uygulama içi (ADR 0068). Kuyruğa atılmaz: uyarı hakkıyla aynı DB işleminde yazılır. */
class ProjectBudgetNotification extends Notification
{
    public function __construct(public readonly Project $project, public readonly int $spent) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $budget = (int) $this->project->budget_minor;
        $money = fn (int $minor) => number_format($minor / 100, 2, ',', '.').' '.$this->project->budget_currency;
        $what = '“'.PaymentReminders::title($this->project->name).'” projesinin '.($this->project->isOngoing() ? 'bu ayki ' : '').'bütçesi';
        $over = $this->spent > $budget;

        return [
            'title' => $over ? 'Proje bütçesi aşıldı' : 'Proje bütçesi doluyor',
            'body' => $over
                ? "{$what} {$money($this->spent - $budget)} aşıldı: {$money($budget)} bütçeye karşı {$money($this->spent)} harcandı."
                : "{$what} %".ProjectBudgets::percent($this->spent, $budget)." doldu. Kalan: {$money($budget - $this->spent)}.",
            'project_id' => $this->project->id,
            'url' => '/projects/'.$this->project->id,
        ];
    }
}
