<?php

namespace App\Services\Inflation;

use App\Models\User;
use App\Notifications\InflationNotification;
use App\Services\Insights\ClaimConflict;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Yeni TÜFE ayı için kişisel enflasyon bildirimi (ADR 0028).
 *
 * Genel endeksin son ayı yeterince yeniyse, ayarı açık ve henüz o ay için
 * bildirim almamış kullanıcılar 200'lük gruplarla gezilir. Her grup için
 * hesap tek sorguyla yapılır; haklar (inflation_notices) ve bildirimler aynı
 * DB işleminde toplu yazılır. Eşzamanlı ikinci bir çalışma hakkın birini
 * önce almışsa toplu yazma geri alınır ve kullanıcılar tek tek denenir:
 * benzersiz dizin her kullanıcıya en çok bir bildirim gitmesini sağlar.
 */
final class InflationNotifier
{
    private const CHUNK = 200;

    public function __construct(private CpiRates $cpi, private InflationCalculator $calculator) {}

    public function run(CarbonImmutable $today): int
    {
        $latest = $this->cpi->all()['latest'];
        $oldest = $today->startOfMonth()->subMonthsNoOverflow((int) config('inflation.notify_max_age_months', 2))->format('Y-m');
        if ($latest === null || $latest < $oldest) {
            return 0;
        }
        $period = $latest.'-01';

        $sent = 0;
        User::query()
            ->where('is_demo', false)
            ->whereNull('deletion_scheduled_at')
            ->where('inflation_notifications', true)
            ->whereNotExists(fn (Builder $q) => $q->from('inflation_notices')
                ->whereColumn('inflation_notices.user_id', 'users.id')
                ->where('inflation_notices.period', $period))
            ->select(['id', 'currency'])
            ->chunkById(self::CHUNK, function (Collection $users) use ($latest, $period, &$sent) {
                $sent += $this->notifyChunk($users->keyBy('id'), $latest, $period);
            });

        return $sent;
    }

    /** @param  Collection<int, User>  $users */
    private function notifyChunk(Collection $users, string $latest, string $period): int
    {
        $summaries = $this->calculator->summaries($users->map(fn (User $u) => (string) ($u->currency ?: 'TRY'))->all());
        $notifications = [];
        foreach ($summaries as $userId => $s) {
            if ($s['status'] === 'ok' && $s['period'] === $latest) {
                $notifications[$userId] = new InflationNotification($s['period'], $s['months'], $s['personal']['change'], $s['official']['change'], $s['groups'][0]['group'] ?? null);
            }
        }
        if ($notifications === []) {
            return 0;
        }

        try {
            return DB::transaction(function () use ($users, $notifications, $period) {
                $claims = array_map(fn (int $id) => ['user_id' => $id, 'period' => $period, 'created_at' => now()], array_keys($notifications));
                if (DB::table('inflation_notices')->insertOrIgnore($claims) !== count($claims)) {
                    throw new ClaimConflict;
                }
                $rows = [];
                foreach ($notifications as $userId => $notification) {
                    $rows[] = $this->row($users[$userId], $notification);
                }
                DB::table('notifications')->insert($rows);

                return count($rows);
            });
        } catch (ClaimConflict) {
        }

        $count = 0;
        foreach ($notifications as $userId => $notification) {
            $count += DB::transaction(function () use ($users, $userId, $notification, $period) {
                if (DB::table('inflation_notices')->insertOrIgnore(['user_id' => $userId, 'period' => $period, 'created_at' => now()]) !== 1) {
                    return 0;
                }
                $users[$userId]->notify($notification);

                return 1;
            });
        }

        return $count;
    }

    /** @return array<string, mixed> */
    private function row(User $user, InflationNotification $notification): array
    {
        return [
            'id' => (string) Str::uuid(),
            'type' => $notification::class,
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id' => $user->id,
            'data' => json_encode($notification->toArray($user), JSON_THROW_ON_ERROR),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }
}
