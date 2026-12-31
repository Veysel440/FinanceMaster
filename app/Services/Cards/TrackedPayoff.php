<?php

namespace App\Services\Cards;

use App\Models\SavedCardPayoff;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * İzlenen borçtan çıkış planı (ADR 0084): plandaki kartların gerçek borcu, planın geçen ay sonunda
 * bıraktığı borçla karşılaştırılır. Bu ayın ödemesi bugünkü borçtan yeniden hesaplanır.
 *
 * @phpstan-type Payment array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool}
 * @phpstan-type Tracked array{plan: SavedCardPayoff, status: 'started'|'on_track'|'behind'|'done', owed: int, expected: int|null, behind: int, planned_end: CarbonImmutable, current_end: CarbonImmutable|null, least: int|null, start: CarbonImmutable, next_month: CarbonImmutable, next: list<array{id: int, name: string, amount: int}>, payments: list<array<int, int>>}
 */
final class TrackedPayoff
{
    /** Bu kadar fark "geride" sayılmaz: bankanın gün gün işlettiği faiz plandan biraz sapar. */
    private const TOLERANCE = 100_00;

    public function __construct(private CardPayoff $payoff, private CardOverview $overview) {}

    /**
     * Planı kaydeder; varsa öncekinin yerine geçer.
     *
     * @param  array<int, int>  $rates
     * @return bool Tutar asgarilere yetmiyorsa ya da borç yoksa false.
     */
    public function save(int $userId, int $monthly, array $rates, string $sort, CarbonImmutable $today): bool
    {
        ['cards' => $cards, 'start' => $start] = $this->payoff->cards($userId, $today);
        $run = $cards === [] ? null : $this->payoff->run($cards, $monthly, $rates)['plans'];
        $plan = $run[$sort] ?? $run[CardPayoff::HIGHEST_RATE] ?? null;
        if ($plan === null) {
            return false;
        }
        $ids = array_column($cards, 'id');
        SavedCardPayoff::updateOrCreate(['user_id' => $userId], [
            'monthly_minor' => $monthly, 'sort' => $sort, 'rates' => array_intersect_key($rates, array_flip($ids)), 'card_ids' => $ids,
            'start_month' => $start, 'balances' => $plan['balances'],
        ]);

        return true;
    }

    /** @return Tracked|null */
    public function for(int $userId, CarbonImmutable $today): ?array
    {
        $plan = SavedCardPayoff::where('user_id', $userId)->first();

        return $plan === null ? null : SharedReads::block(fn () => $this->track($plan, $userId, $today->startOfDay()));
    }

    /**
     * Harcama planı için (ADR 0059): izlenen kartların bütün ekstresi yerine plandaki ödemesi. Plan yoksa,
     * bittiyse ya da tutar artık asgarilere yetmiyorsa null.
     *
     * @param  list<Payment>  $payments  CashLine'ın kart ödemeleri.
     * @return array{card_ids: list<int>, payments: list<Payment>}|null
     */
    public function payments(int $userId, array $payments, CarbonImmutable $today, CarbonImmutable $end): ?array
    {
        $tracked = $this->for($userId, $today);
        if ($tracked === null || $tracked['payments'] === []) {
            return null;
        }
        $ids = $tracked['plan']->card_ids;
        $out = array_values(array_filter($payments, fn (array $p) => ! in_array($p['account_id'], $ids, true)));
        foreach ($this->overview->forUser($userId, $today)['cards'] as $card) {
            if (! in_array($card['account_id'], $ids, true)) {
                continue;
            }
            // Ayın ilk son ödeme günü; o ay ekstre görünmüyorsa kartın her ayki günü.
            $dates = [];
            foreach ($payments as $p) {
                if ($p['account_id'] === $card['account_id']) {
                    $dates[substr($p['date'], 0, 7)] = min($p['date'], $dates[substr($p['date'], 0, 7)] ?? $p['date']);
                }
            }
            $day = $card['current_period'] === null ? $today->day : (int) substr($card['current_period']['due_on'], 8, 2);
            foreach ($tracked['payments'] as $i => $paid) {
                $month = $tracked['start']->addMonths($i);
                if ($month > $end) {
                    break;
                }
                $date = $dates[$month->format('Y-m')] ?? $month->setDay(min($day, $month->daysInMonth))->toDateString();
                if (($paid[$card['account_id']] ?? 0) > 0 && $date <= $end->toDateString()) {
                    $out[] = ['date' => max($date, $today->toDateString()), 'account_id' => $card['account_id'], 'title' => (string) $card['name'], 'amount_minor' => $paid[$card['account_id']], 'estimated' => $i > 0];
                }
            }
        }

        return ['card_ids' => $ids, 'payments' => $out];
    }

    /** @return Tracked */
    private function track(SavedCardPayoff $plan, int $userId, CarbonImmutable $today): array
    {
        $owed = 0;
        foreach ($this->overview->forUser($userId, $today)['cards'] as $c) {
            $owed += in_array($c['account_id'], $plan->card_ids, true) ? $c['debt_minor'] + $c['pending_installments_minor'] : 0;
        }
        ['cards' => $cards, 'start' => $start] = $this->payoff->cards($userId, $today);
        $cards = array_values(array_filter($cards, fn (array $c) => in_array($c['id'], $plan->card_ids, true)));
        $run = $cards === [] ? null : $this->payoff->run($cards, $plan->monthly_minor, $plan->rates);
        $now = $run['plans'][$plan->sort] ?? $run['plans'][CardPayoff::HIGHEST_RATE] ?? null;

        // Planın bitmiş ayları: içinde bulunulan ayın ödemesi henüz yapılmamış olabilir.
        $over = ($today->year - $plan->start_month->year) * 12 + $today->month - $plan->start_month->month;
        $expected = $over <= 0 ? null : ($plan->balances[$over - 1] ?? 0);
        $names = array_column($cards, 'name', 'id');
        // Bu ayın ödemesi yapıldıysa sıradaki, ödeme kalan ilk aydır.
        $next = 0;
        while (isset($now['payments'][$next + 1]) && array_sum($now['payments'][$next]) === 0) {
            $next++;
        }
        $due = array_filter($now['payments'][$next] ?? []);

        return [
            'plan' => $plan,
            'status' => match (true) {
                $owed === 0 => 'done',
                $expected === null => 'started',
                $owed > $expected + self::TOLERANCE => 'behind',
                default => 'on_track',
            },
            'owed' => $owed,
            'expected' => $expected,
            'behind' => $expected === null ? 0 : max(0, $owed - $expected),
            'planned_end' => $plan->start_month->addMonths(count($plan->balances) - 1),
            'current_end' => $now === null ? null : $start->addMonths($now['months'] - 1),
            'least' => $run['least'] ?? null,
            'start' => $start,
            'next_month' => $start->addMonths($next),
            'next' => array_map(fn (int $id, int $minor) => ['id' => $id, 'name' => $names[$id], 'amount' => $minor], array_keys($due), $due),
            'payments' => $now['payments'] ?? [],
        ];
    }
}
