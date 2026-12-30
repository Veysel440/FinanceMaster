<?php

namespace App\Services\Cards;

use App\Domain\Card\CardPayoffPlan;
use App\Domain\Card\CardRules;
use App\Domain\Card\InstallmentSchedule;
use App\Domain\Card\Restructuring;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * "Borçtan çıkış planı" (ADR 0084): TL kartlardaki borç yalnızca asgari ödenirse ve ayda belli
 * bir tutar ayrılırsa ne zaman biter, ne kadar faiz işler? Planı TrackedPayoff kaydeder.
 *
 * @phpstan-import-type Card from CardPayoffPlan
 */
final class CardPayoff
{
    public const HIGHEST_RATE = 'rate';

    public const SMALLEST = 'small';

    public function __construct(private CardOverview $overview) {}

    /**
     * Hesaba giren kartlar. Limiti bilinmeyenin asgarisi de bilinmez; ayrı döner.
     *
     * @return array{cards: list<array{id: int, name: string, debt: int, pending: int, limit: int, accrued: int, paid: int, statements: array<int, int>}>, without_limit: list<array{id: int, name: string}>, start: CarbonImmutable}
     */
    public function cards(int $userId, CarbonImmutable $today): array
    {
        return SharedReads::block(function () use ($userId, $today) {
            $today = $today->startOfDay();
            $dues = [];
            foreach ($this->overview->dueDates($userId, $today, $today->addMonths(InstallmentSchedule::MAX_COUNT + 2), $today) as $due) {
                $dues[$due['account_id']][] = $due;
            }

            $ledger = CardLedger::forUser($userId, $today->subMonths(3), $today);
            $cards = $withoutLimit = [];
            foreach ($this->overview->forUser($userId, $today)['cards'] as $c) {
                if ($c['currency'] !== 'TRY' || $c['debt_minor'] + $c['pending_installments_minor'] === 0) {
                    continue;
                }
                if ($c['limit_minor'] === null) {
                    $withoutLimit[] = ['id' => $c['account_id'], 'name' => $c['name']];

                    continue;
                }
                $cards[] = ['id' => $c['account_id'], 'name' => $c['name'], 'debt' => $c['debt_minor'], 'pending' => $c['pending_installments_minor'], 'limit' => $c['limit_minor'], 'paid' => $this->paid($c, $ledger, $today), ...$this->statements($c, $dues[$c['account_id']] ?? [], $today)];
            }

            // İlk ödemesi en yakın olan kartın ayı 0. aydır.
            $start = $cards === [] ? 0 : min(array_map(fn (array $c) => min(array_keys($c['statements'])), $cards));
            $cards = array_map(fn (array $c) => [...$c, 'paid' => $c['paid'][$start] ?? 0, 'statements' => array_combine(array_map(fn (int $m) => $m - $start, array_keys($c['statements'])), $c['statements'])], $cards);

            return ['cards' => $cards, 'without_limit' => $withoutLimit, 'start' => $today->startOfMonth()->addMonths($start)];
        });
    }

    /**
     * `plans` boşsa tutar asgari ödemelere yetmiyordur; `least` en az gereken tutardır.
     *
     * @param  list<array{id: int, name: string, debt: int, pending: int, limit: int, accrued: int, paid: int, statements: array<int, int>}>  $cards
     * @param  array<int, int>  $rates  Kullanıcının yazdığı aylık oranlar (kart → on binde bir).
     * @return array{least: int, minimum: array{months: int, interest: int}, plans: array<string, array{months: int, interest: int, first: array<int, int>, finished: array<int, int>, payments: list<array<int, int>>, balances: list<int>}>, best: string}
     */
    public function run(array $cards, int $monthly, array $rates): array
    {
        $debts = [];
        $accrued = 0;
        foreach ($cards as $c) {
            $rate = $rates[$c['id']] ?? null;
            // Vadesi geçmiş borcun ilk ödemeye kadarki faizi.
            $late = CardRules::interest($c['accrued'], $rate ?? CardRules::maxRate($c['accrued']));
            $accrued += $late;
            $first = min(array_keys($c['statements']));
            $c['statements'][$first] += $late;
            $debts[] = ['id' => $c['id'], 'limit' => $c['limit'], 'rate' => $rate, 'statements' => $c['statements'], 'paid' => $c['paid'],
                'key' => [$rate ?? CardRules::maxRate($c['debt'] + $c['pending']), $c['debt'] + $c['pending']]];
        }
        $orders = [
            self::HIGHEST_RATE => fn (array $a, array $b) => [-$a['key'][0], $a['key'][1], $a['id']] <=> [-$b['key'][0], $b['key'][1], $b['id']],
            self::SMALLEST => fn (array $a, array $b) => [$a['key'][1], $a['id']] <=> [$b['key'][1], $b['id']],
        ];

        $sorted = [];
        foreach ($orders as $name => $order) {
            usort($debts, $order);
            // Aynı sıra iki kez gösterilmez.
            if (! in_array($debts, $sorted, true)) {
                $sorted[$name] = $debts;
            }
        }
        // Sıra, sonraki ayların asgarisini değiştirebilir: tutar iki sırada da yetmelidir.
        $least = max(array_map(CardPayoffPlan::leastMonthly(...), $sorted));
        $minimum = CardPayoffPlan::run($debts, null);

        $plans = [];
        foreach ($monthly < $least ? [] : $sorted as $name => $order) {
            $run = CardPayoffPlan::run($order, $monthly);
            asort($run['finished']);
            $plan = ['months' => $run['months'], 'interest' => $run['interest'] + $accrued, 'first' => $run['first'], 'finished' => $run['finished'], 'payments' => $run['payments'], 'balances' => $run['balances']];
            // Para her sırada aynı yere gidiyorsa (hepsi ilk ay ödeniyorsa) tek plan gösterilir.
            if (! in_array($plan, $plans)) {
                $plans[$name] = $plan;
            }
        }

        return [
            'least' => $least,
            'minimum' => ['months' => $minimum['months'], 'interest' => $minimum['interest'] + $accrued],
            'plans' => $plans,
            'best' => ($plans[self::SMALLEST]['interest'] ?? PHP_INT_MAX) < ($plans[self::HIGHEST_RATE]['interest'] ?? 0) ? self::SMALLEST : self::HIGHEST_RATE,
        ];
    }

    /**
     * Borç bugün yapılandırılırsa: vade → taksit ve borcun üstüne ödenen. Başvuru süresi bittiyse boştur.
     *
     * @param  list<array{debt: int, pending: int, ...}>  $cards
     * @return array<int, Restructuring>
     */
    public function restructured(array $cards, CarbonImmutable $today): array
    {
        if ($today->toDateString() > Restructuring::LAST_DAY) {
            return [];
        }
        $debt = array_sum(array_column($cards, 'debt')) + array_sum(array_column($cards, 'pending'));

        return array_combine(Restructuring::TERMS, array_map(fn (int $months) => Restructuring::of($debt, $months), Restructuring::TERMS));
    }

    /**
     * Birden çok kart varsa her biri ayrı da yapılandırılabilir; tek kartta ya da süre bittiyse boştur.
     *
     * @param  list<array{id: int, name: string, debt: int, pending: int, ...}>  $cards
     * @return list<array{id: int, name: string, terms: array<int, Restructuring>}>
     */
    public function restructuredPerCard(array $cards, CarbonImmutable $today): array
    {
        if (count($cards) < 2 || $this->restructured($cards, $today) === []) {
            return [];
        }

        return array_map(fn (array $c) => ['id' => $c['id'], 'name' => $c['name'], 'terms' => $this->restructured([$c], $today)], $cards);
    }

    /**
     * Sıradaki son ödeme için şimdiden yapılan ödeme, vade ayına göre (0 = bu ay): kesimden beri gelenler,
     * kesim günü girilmemişse bu ay gelenler. Vadesi geçen ekstrenin ödemesi sayılmaz.
     *
     * shortcut: borcu tamamen kapanan kart hesaba girmediği için o ayki son ödemesi diğer kartların payından
     * düşülmez; ay dönünce düzelir. Çok kartlı kullanımda rahatsız ederse kapanan kartın ödemesi de taşınmalı.
     *
     * @param  array<string, mixed>  $card  CardOverview kartı.
     * @return array<int, int>
     */
    private function paid(array $card, CardLedger $ledger, CarbonImmutable $today): array
    {
        $last = $card['last_statement'];
        if ($last === null) {
            return [0 => $ledger->paid($card['account_id'], $today->startOfMonth(), $today)];
        }
        $due = CarbonImmutable::parse($last['due_on']);

        return $last['days_left'] < 0 ? [] : [($due->year - $today->year) * 12 + $due->month - $today->month => $ledger->paid($card['account_id'], CarbonImmutable::parse($last['closing_on'])->addDay(), $today)];
    }

    /**
     * Bugünkü borç ve bekleyen taksitler, ödenecekleri aya göre (0 = bu ay). Kesilmiş ekstre kendi son
     * ödeme ayında, vadesi geçmiş ya da vadesi bilinmeyen borç sıradaki son ödeme gününde ödenir.
     *
     * @param  array<string, mixed>  $card  CardOverview kartı.
     * @param  list<array<string, mixed>>  $dues
     * @return array{statements: non-empty-array<int, int>, accrued: int}
     */
    private function statements(array $card, array $dues, CarbonImmutable $today): array
    {
        $month = fn (string $date): int => ((int) substr($date, 0, 4) - $today->year) * 12 + (int) substr($date, 5, 2) - $today->month;
        $statements = [];
        foreach ($dues as $due) {
            $statements[$month($due['date'])] = ($statements[$month($due['date'])] ?? 0) + $due['remaining_minor'];
        }
        if ($statements === []) {
            // Kesim günü girilmemiş: borç bu ay, taksitler düşecekleri ay.
            $statements = [0 => $card['debt_minor']];
            foreach ($card['schedule'] as $row) {
                $statements[$month($row['month'].'-01')] = ($statements[$month($row['month'].'-01')] ?? 0) + $row['amount_minor'];
            }

            return ['statements' => $statements, 'accrued' => 0];
        }
        $overdue = max(0, $card['debt_minor'] + $card['pending_installments_minor'] - array_sum($statements));
        $statements[array_key_first($statements)] += $overdue;
        // Yalnızca hesabın açılış borcu olduğu bilinen kısımda vade bilinmez; faiz işlediği söylenemez.
        $late = $card['past_due'] || ($card['last_statement']['remaining_minor'] > 0 && $card['last_statement']['days_left'] < 0);

        return ['statements' => array_filter($statements) ?: $statements, 'accrued' => $late ? $overdue : 0];
    }
}
