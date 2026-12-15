<?php

namespace App\Services\Hosting;

use Illuminate\Console\Scheduling\Schedule;

/**
 * Görevleri bu süreçte sırayla çalıştıran zamanlama (ADR 0033). Arka plan
 * görevleri (demo havuzu, kuyruk) en sona alınır: uzun sürseler de düşseler
 * de aynı dakikanın taksit ve düzenli işlem görevleri önce bitmiş olur.
 */
class InlineSchedule extends Schedule
{
    public function exec($command, array $parameters = [])
    {
        if ($parameters !== []) {
            $command .= ' '.$this->compileParameters($parameters);
        }

        $this->events[] = $event = new InlineEvent($this->eventMutex, $command, $this->timezone);
        $this->mergePendingAttributes($event);

        return $event;
    }

    public function dueEvents($app)
    {
        return parent::dueEvents($app)
            ->sortBy(fn ($event) => $event instanceof InlineEvent && $event->deferred ? 1 : 0)
            ->values();
    }
}
