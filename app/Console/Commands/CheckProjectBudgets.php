<?php

namespace App\Console\Commands;

use App\Services\Projects\ProjectBudgetAlerts;
use Illuminate\Console\Command;

/** Bütçesi dolan ya da aşılan projeler için uygulama içi uyarı yazar (ADR 0068). */
class CheckProjectBudgets extends Command
{
    protected $signature = 'finance:check-project-budgets';

    protected $description = 'Bütçesi dolan ya da aşılan projeler için uyarı yazar.';

    public function handle(ProjectBudgetAlerts $alerts): int
    {
        $count = $alerts->scan();
        $this->info("{$count} proje bütçesi uyarısı yazıldı.");

        return self::SUCCESS;
    }
}
