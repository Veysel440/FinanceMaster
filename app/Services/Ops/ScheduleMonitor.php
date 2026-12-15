<?php

namespace App\Services\Ops;

use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Zamanlanmış görevlerin sonucunu izler.
 *
 * - Başarısız bitiş (istisna ya da sıfırdan farklı çıkış kodu) günlüğe
 *   yazılır ve yöneticiye bildirilir.
 * - Başarılı bitiş görev başına bir "son başarı" zamanı bırakır.
 *   finance:ops:check her görev için cron ifadesinden gelmesi gereken son
 *   çalıştırmayı hesaplar; o çalıştırmadan sonra başarı yoksa ve bekleme
 *   payı geçtiyse görev gecikmiştir. Zamanlayıcının tamamen durması da
 *   böyle görünür: bütün görevler gecikir.
 */
final class ScheduleMonitor
{
    private const SINCE_KEY = 'ops:monitor:since';

    public function __construct(private OpsAlerter $alerter) {}

    public function succeeded(Event $event): void
    {
        Cache::forever($this->key($event), now()->getTimestamp());
    }

    public function failed(Event $event, ?Throwable $exception = null): void
    {
        $name = self::name($event);
        $this->alerter->alert(
            'SCHEDULED_TASK_FAILED',
            'task:'.$name,
            "Zamanlanmış görev başarısız: {$name}",
            [
                "Görev: {$name}",
                'Neden: '.($exception !== null ? $exception::class : 'çıkış kodu '.$event->exitCode),
            ],
            ['task' => $name, 'exit_code' => $event->exitCode, 'exception' => $exception !== null ? $exception::class : null],
        );
    }

    public function finished(Event $event): void
    {
        if ($event->exitCode !== null && $event->exitCode !== 0) {
            $this->failed($event);

            return;
        }

        $this->succeeded($event);
    }

    /**
     * Gelmesi gereken son çalıştırmasından sonra başarıyla bitmemiş görevler.
     *
     * @return list<array{task: string, due: Carbon, last: ?Carbon}>
     */
    public function late(Schedule $schedule): array
    {
        $grace = max(1, (int) config('ops.task_grace_minutes', 15));
        $now = now();
        $late = [];
        // İzlemenin başladığı an: yeni kurulumda (ya da önbellek silinince)
        // daha önce hiç çalışmamış aylık görev hemen "gecikmiş" sayılmasın.
        Cache::add(self::SINCE_KEY, $now->getTimestamp());
        $since = (int) Cache::get(self::SINCE_KEY, $now->getTimestamp());

        foreach ($schedule->events() as $event) {
            $timezone = $event->timezone instanceof \DateTimeZone ? $event->timezone->getName() : (string) ($event->timezone ?: config('app.timezone'));
            // Uzun süren görev (yedek) kilidi kadar pay alır. Bakılan, en az bu
            // pay kadar önce başlamış olması gereken son çalıştırmadır.
            $allowed = max($grace, $event->withoutOverlapping ? (int) $event->expiresAt : 0);
            $due = Carbon::instance((new CronExpression($event->expression))
                ->getPreviousRunDate($now->copy()->subMinutes($allowed)->setTimezone($timezone), 0, true));

            $last = Cache::get($this->key($event));
            if ((is_int($last) ? $last : $since) < $due->getTimestamp()) {
                $late[] = ['task' => self::name($event), 'due' => $due, 'last' => is_int($last) ? Carbon::createFromTimestamp($last) : null];
            }
        }

        return $late;
    }

    /** Herhangi bir görevin en son başarısı; cron hiç çalışmadıysa null. */
    public function lastSuccess(Schedule $schedule): ?Carbon
    {
        $times = array_filter(array_map(fn (Event $event) => Cache::get($this->key($event)), $schedule->events()), 'is_int');

        return $times === [] ? null : Carbon::createFromTimestamp(max($times));
    }

    /** "'php' 'artisan' finance:x --y" → "finance:x --y" */
    public static function name(Event $event): string
    {
        $command = (string) ($event->command ?? $event->description ?? 'closure');
        $at = strpos($command, 'artisan');

        return trim(str_replace(["'", '"'], '', $at === false ? $command : substr($command, $at + 7)));
    }

    private function key(Event $event): string
    {
        return 'ops:task:'.hash('sha256', $event->expression.'|'.self::name($event));
    }
}
