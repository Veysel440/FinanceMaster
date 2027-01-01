<?php

namespace App\Services\Stocks;

use App\Domain\Card\CardRules;
use App\Services\Cards\CardOverview;
use App\Services\Cards\CashLine;
use App\Services\Planning\EmergencyFund;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;

/**
 * "Borsaya başlamadan önce" (ADR 0097): kullanıcının TL kayıtlarından üç bilgi.
 * Puan, sonuç ve "al / alma" yoktur; eksik kayıt eksik diye söylenir.
 */
final class StockStart
{
    public const DAYS = 30;

    public function __construct(private EmergencyFund $fund, private CardOverview $cards, private CashLine $cash) {}

    /**
     * @return array{
     *     fund: array{covered: array{months: int, days: int}|null, target_months: int, chosen: bool},
     *     cards: array{debt_minor: int, late_minor: int, rate: int}|null,
     *     cash: array{now_minor: int, payments_minor: int, income_minor: int}|null,
     * } "cards" TL kartı, "cash" TL hesabı yoksa null. "rate" geciken kısma uygulanabilecek en yüksek aylık oran, on binde bir.
     */
    public function for(int $userId, CarbonImmutable $today): array
    {
        return SharedReads::block(function () use ($userId, $today) {
            $fund = $this->fund->for($userId, 'TRY', $today);
            $cards = array_filter($this->cards->forUser($userId, $today)['cards'], fn (array $c) => $c['currency'] === 'TRY');
            $late = array_filter($cards, fn (array $c) => $c['overdue_minor'] > 0);
            $line = array_column($this->cash->forecasts($userId, self::DAYS, $today), null, 'currency')['TRY'] ?? null;
            $sum = fn (string $type): int => array_sum(array_column(array_filter($line['items'] ?? [], fn (array $i) => $i['type'] === $type && ! $i['on_card']), 'amount_minor'));

            return [
                'fund' => [
                    // Hesap seçilmemiş ve elle birikim yazılmamışsa "0 ay" yanıltır.
                    'chosen' => $fund['account_ids'] !== [] || $fund['fund_minor'] > 0,
                    'covered' => $fund['covered'] ?? null,
                    'target_months' => $fund['target_months'],
                ],
                'cards' => $cards === [] ? null : [
                    'debt_minor' => array_sum(array_column($cards, 'debt_minor')),
                    'late_minor' => array_sum(array_column($late, 'overdue_minor')),
                    'rate' => max([0, ...array_map(fn (array $c) => CardRules::maxRate($c['overdue_minor']), $late)]),
                ],
                'cash' => $line === null ? null : [
                    'now_minor' => $line['start_cash_minor'],
                    'payments_minor' => $sum('expense') + array_sum(array_column($line['card_payments'], 'amount_minor')),
                    'income_minor' => $sum('income'),
                ],
            ];
        });
    }
}
