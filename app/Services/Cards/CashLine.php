<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementCycle;
use App\Services\Planning\CashflowForecast;
use Carbon\CarbonImmutable;

/**
 * Nakit akışı tahmini, kart borçları ve kart kalemleri son ödeme gününde
 * hesaptan çıkacak biçimde (ADR 0042). Taksit denemesi ve harcama planı
 * aynı çizgiyi kullanır.
 *
 * @phpstan-import-type Points from CashTiming
 *
 * @phpstan-type Card array<string, mixed>
 */
final class CashLine
{
    public function __construct(private CardOverview $overview, private CashflowForecast $forecast) {}

    /**
     * @param  list<int>|null  $spending  Paranın çıktığı hesaplar; null ise bütün hesaplar. Kartlar her durumda girer.
     * @return array{forecast: array<string, mixed>|null, points: Points, timing: CashTiming, cards: list<Card>, cycles: array<int, StatementCycle>, payments: list<array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool}>}
     */
    public function build(int $userId, string $currency, int $days, CarbonImmutable $today, ?array $spending = null): array
    {
        $timing = new CashTiming($today);
        $cards = array_values(array_filter($this->overview->forUser($userId, $today)['cards'], fn (array $c) => $c['currency'] === $currency));
        $scope = $spending === null ? null : [...$spending, ...array_column($cards, 'account_id')];
        $forecast = array_column($this->forecast->forecast($userId, $days, $today, accountIds: $scope), null, 'currency')[$currency] ?? null;
        $result = ['forecast' => $forecast, 'points' => [], 'timing' => $timing, 'cards' => $cards, 'cycles' => [], 'payments' => []];
        if ($forecast === null) {
            return $result;
        }

        $names = array_column($cards, 'name', 'account_id');
        $due = [];
        $confirmed = [];
        // Karta yazılan tutar $from günü çizgiden düşülmüş, hesaptan $until günü çıkacak.
        $charge = function (int $card, int $minor, int $from, int $until) use ($timing, &$due) {
            $timing->defer($minor, $from, $until);
            $due[$card][$until] = ($due[$card][$until] ?? 0) + $minor;
        };

        $cycles = [];
        foreach ($cards as $c) {
            if ($c['last_statement'] === null) {
                // Kesim günü bilinmiyor: borç bugün ödenecek sayılır.
                $charge($c['account_id'], $c['debt_minor'], 0, 0);

                continue;
            }
            $cycles[$c['account_id']] = new StatementCycle($c['statement_day'], $c['payment_due_days']);
            // Bugünkü borç: vadesi geçen bugün, kesilmiş ekstreler kendi son ödeme gününde, gerisi açık dönemin gününde.
            $open = $c['debt_minor'];
            foreach ([['days_left' => 0, 'remaining_minor' => $c['overdue_minor']], $c['previous_due'], $c['last_statement']] as $s) {
                if ($s !== null && $s['remaining_minor'] > 0) {
                    $day = max(0, $s['days_left']);
                    $confirmed[$c['account_id']][$day] = true;
                    $charge($c['account_id'], $s['remaining_minor'], 0, $day);
                    $open -= $s['remaining_minor'];
                }
            }
            $charge($c['account_id'], $open, 0, $timing->dueDay($cycles[$c['account_id']], $today));
        }

        $dayOf = array_flip(array_column($forecast['points'], 'date'));
        $dates = [];
        foreach ($forecast['items'] as $item) {
            if (! isset($names[$item['account_id'] ?? 0])) {
                continue;
            }
            $date = $dates[$item['date']] ??= CarbonImmutable::parse($item['date']);
            $charge($item['account_id'], $item['type'] === 'expense' ? $item['amount_minor'] : -$item['amount_minor'], $dayOf[$item['date']], $timing->dueDay($cycles[$item['account_id']] ?? null, $date));
        }

        foreach ($due as $card => $byDay) {
            foreach ($byDay as $day => $minor) {
                if ($minor !== 0) {
                    $result['payments'][] = ['date' => $today->addDays($day)->toDateString(), 'account_id' => $card, 'title' => (string) $names[$card], 'amount_minor' => $minor, 'estimated' => ! isset($confirmed[$card][$day])];
                }
            }
        }

        return [...$result, 'points' => $timing->apply($forecast['points']), 'cycles' => $cycles];
    }
}
