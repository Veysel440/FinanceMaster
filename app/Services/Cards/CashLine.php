<?php

namespace App\Services\Cards;

use App\Domain\Card\StatementCycle;
use App\Services\Planning\CashflowForecast;
use App\Services\Planning\Scenarios\ScenarioSimulator;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * Nakit akışı tahmini, kart borçları ve kart kalemleri son ödeme gününde
 * hesaptan çıkacak biçimde (ADR 0042). Nakit akışı sayfası, taksit denemesi
 * ve harcama planı aynı çizgiyi kullanır.
 *
 * @phpstan-import-type Points from CashTiming
 *
 * @phpstan-type Card array<string, mixed>
 */
final class CashLine
{
    public function __construct(private CardOverview $overview, private CashflowForecast $forecast) {}

    /**
     * Nakit akışı sayfasının ve API'nin tahmini, her para birimi için (ADR 0074).
     * Bakiyeler hesaplardaki paradır; `start_minor` yine kart borcu düşülmüş bakiyedir.
     * `card_debt_after_minor`: dönem bitince ödenmemiş kart borcu, kartlarda kalan fazla
     * ödeme düşülmüş. Dönem sonu bakiyesinden çıkarılınca CashflowForecast'ın sonucu kalır.
     *
     * @return list<array<string, mixed>>
     */
    public function forecasts(int $userId, int $days, CarbonImmutable $today): array
    {
        return SharedReads::block(function () use ($userId, $days, $today) {
            $cards = collect($this->overview->forUser($userId, $today)['cards'])->groupBy('currency');

            return array_map(function (array $forecast) use ($cards, $today) {
                $own = array_values($cards->get($forecast['currency'], collect())->all());
                $line = $this->line($forecast, $own, new CashTiming($today), $today);
                $points = CashTiming::pay($line['points'], $line['credits']);
                $last = $points[array_key_last($points)];
                [$inside, $after] = collect($line['payments'])->partition(fn (array $p) => $p['date'] <= $last['date']);
                $cardIds = array_flip(array_column($own, 'account_id'));

                return [
                    ...$forecast,
                    'start_cash_minor' => $forecast['start_minor'] + array_sum(array_column($own, 'debt_minor')) - array_sum(array_column($own, 'credit_minor')),
                    'end_minor' => ['low' => $last['low_minor'], 'expected' => $last['expected_minor'], 'high' => $last['high_minor']],
                    'lowest' => ScenarioSimulator::outlook($points)['lowest'],
                    'points' => $points,
                    'items' => array_map(fn (array $i) => [...$i, 'on_card' => isset($cardIds[$i['account_id'] ?? 0])], $forecast['items']),
                    'card_payments' => $inside->sortBy([['date', 'asc'], ['account_id', 'asc']])->values()->all(),
                    'card_debt_after_minor' => (int) $after->sum('amount_minor') - $line['credit_left'],
                ];
            }, $this->forecast->forecast($userId, $days, $today));
        });
    }

    /**
     * @param  list<int>|null  $spending  Paranın çıktığı hesaplar; null ise bütün hesaplar. Kartlar her durumda girer.
     * @return array{forecast: array<string, mixed>|null, points: Points, timing: CashTiming, cards: list<Card>, cycles: array<int, StatementCycle>, payments: list<array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool}>, credits: list<array{day: int, minor: int}>, credit_left: int}
     */
    public function build(int $userId, string $currency, int $days, CarbonImmutable $today, ?array $spending = null): array
    {
        $timing = new CashTiming($today);
        $cards = array_values(array_filter($this->overview->forUser($userId, $today)['cards'], fn (array $c) => $c['currency'] === $currency));
        $scope = $spending === null ? null : [...$spending, ...array_column($cards, 'account_id')];
        $forecast = array_column($this->forecast->forecast($userId, $days, $today, accountIds: $scope), null, 'currency')[$currency] ?? null;
        $line = $forecast === null ? ['points' => [], 'cycles' => [], 'payments' => [], 'credits' => [], 'credit_left' => 0] : $this->line($forecast, $cards, $timing, $today);

        return ['forecast' => $forecast, 'timing' => $timing, 'cards' => $cards, ...$line];
    }

    /**
     * `points` kartlardaki fazla ödemeyi para sayar. `credits` çizgiden düşülünce yalnızca hesaplardaki
     * para kalır; fazla ödeme sonraki ekstreleri karşılar, `payments` hesaptan çıkacak tutardır.
     *
     * @param  array<string, mixed>  $forecast
     * @param  list<Card>  $cards  Tahminle aynı birimde.
     * @return array{points: Points, cycles: array<int, StatementCycle>, payments: list<array{date: string, account_id: int, title: string, amount_minor: int, estimated: bool}>, credits: list<array{day: int, minor: int}>, credit_left: int}
     */
    private function line(array $forecast, array $cards, CashTiming $timing, CarbonImmutable $today): array
    {
        $payments = [];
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
            $cycles[$c['account_id']] = $c['cycle'];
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

        $credits = [];
        $creditLeft = 0;
        foreach (array_column($cards, 'credit_minor', 'account_id') as $card => $credit) {
            $credits[] = ['day' => 0, 'minor' => $credit];
            $byDay = $due[$card] ?? [];
            ksort($byDay);
            foreach ($byDay as $day => $minor) {
                // Eksi ekstre (iade) hesaba dönmez, kartta kalır.
                $used = min($credit, $minor);
                $credit -= $used;
                $credits[] = ['day' => $day, 'minor' => -$used];
                $minor -= $used;
                if ($minor > 0) {
                    $payments[] = ['date' => $today->addDays($day)->toDateString(), 'account_id' => $card, 'title' => (string) $names[$card], 'amount_minor' => $minor, 'estimated' => ! isset($confirmed[$card][$day])];
                }
            }
            $creditLeft += $credit;
        }

        return ['points' => $timing->apply($forecast['points']), 'cycles' => $cycles, 'payments' => $payments, 'credits' => $credits, 'credit_left' => $creditLeft];
    }
}
