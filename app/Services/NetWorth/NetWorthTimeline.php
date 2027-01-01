<?php

namespace App\Services\NetWorth;

use App\Domain\Money\CurrencyConverter;

/**
 * Net varlığın ölçüm günlerindeki değeri ve iki ölçüm arasındaki değişimin
 * nedenleri (ADR 0036).
 *
 * Her kalemin değişimi kendi biriminde tam olarak bir nedene yazılır:
 *
 *   savings       gelir − gider
 *   installments  taksitle alınan ve ödenen borç
 *   valuation     elle izlenen kalemin değer değişimi
 *   market        portföydeki altın ve dövizin fiyat değişimi (alışta ödenen makas ve masraf dâhil)
 *   scope         eklenen ya da kapanan hesap/kalem
 *
 * Nedenler dönem sonu kuruyla çevrilir; kalan, dönem başındaki yabancı paranın
 * kur farkıdır (fx). Böylece nedenlerin toplamı her zaman değişimin kendisidir
 * ve tek para biriminde fx tam olarak sıfırdır. Döviz bozdururken piyasa kuruyla
 * bankanın kuru arasındaki fark da kalana, yani fx'e düşer (ADR 0076).
 *
 * Ödenen borç anaparası (repaid) bir neden değildir: hesaptaki para ve borç aynı
 * tutarda azalır. Toplama girmez, ayrı döner (ADR 0075).
 */
final class NetWorthTimeline
{
    public const REASONS = ['savings', 'installments', 'valuation', 'market', 'fx', 'scope'];

    /**
     * @param  list<Position>  $positions
     * @param  non-empty-list<CurrencyConverter>  $converters  Ölçüm başına bir çevirici.
     * @return array{points: list<array{assets: int, debts: int, net: int, empty: bool}>, changes: array<int, array<string, int>>, repaid: array<int, int>, missing: list<string>}
     */
    public static function build(array $positions, array $converters, string $target): array
    {
        $missing = [];
        $usable = [];
        foreach ($positions as $position) {
            $known = array_filter($converters, fn (CurrencyConverter $c) => $c->convert(0, $position->currency, $target) !== null);
            if (count($known) === count($converters)) {
                $usable[] = $position;
            } else {
                $missing[$position->currency] = true;
            }
        }

        $points = [];
        $changes = [];
        $repaid = [];
        foreach ($converters as $k => $converter) {
            // Birim başına toplanıp bir kez çevrilir: yuvarlama kalem sayısıyla büyümez.
            $assets = $debts = $reasons = $paid = [];
            $empty = true;
            foreach ($usable as $p) {
                $now = $p->balances[$k];
                $empty = $empty && $now === null;
                if ($now > 0) {
                    $assets[$p->currency] = ($assets[$p->currency] ?? 0) + $now;
                } elseif ($now < 0) {
                    $debts[$p->currency] = ($debts[$p->currency] ?? 0) - $now;
                }

                $paid[$p->currency] = ($paid[$p->currency] ?? 0) + ($p->repaid[$k] ?? 0);
                $before = $k === 0 ? null : $p->balances[$k - 1];
                $flow = $p->flows[$k] ?? 0;
                if ($k === 0 || ($now === null && $before === null && $flow === 0)) {
                    continue;
                }
                $delta = ($now ?? 0) - ($before ?? 0);
                // Portföye konan para, hesaptan çıkan transferle aynı nedendedir: hesaptan alışta ikisi birbirini götürür.
                // Günde verilen de öyledir; altın gününde kalan değişim fiyattandır (ADR 0094).
                $traded = in_array($p->source, [Position::PORTFOLIO, Position::CIRCLE], true);
                $flowReason = $traded ? 'scope' : 'savings';
                $rest = match (true) {
                    $p->source === Position::INSTALLMENTS && $now !== null => 'installments',
                    $traded => 'market',
                    $p->source === Position::ITEM && $now !== null && $before !== null => 'valuation',
                    // Hesapta kalan: açılış tutarı, kapanan bakiye ve transferler
                    // (iki ucu da sayılan transferlerin toplamı sıfırdır).
                    default => 'scope',
                };
                $reasons[$flowReason][$p->currency] = ($reasons[$flowReason][$p->currency] ?? 0) + $flow;
                $reasons[$rest][$p->currency] = ($reasons[$rest][$p->currency] ?? 0) + $delta - $flow - ($p->exchanged[$k] ?? 0);
            }

            $sum = fn (array $byCurrency): int => array_sum(array_map(
                fn (string $c, int $m) => (int) $converter->convert($m, $c, $target), array_keys($byCurrency), $byCurrency,
            ));
            $points[] = $point = ['assets' => $sum($assets), 'debts' => $sum($debts), 'net' => $sum($assets) - $sum($debts), 'empty' => $empty];

            if ($k > 0) {
                $change = [];
                foreach (self::REASONS as $reason) {
                    $change[$reason] = $sum($reasons[$reason] ?? []);
                }
                $change['fx'] = $point['net'] - $points[$k - 1]['net'] - array_sum($change);
                $changes[$k] = $change;
                $repaid[$k] = $sum($paid);
            }
        }

        return ['points' => $points, 'changes' => $changes, 'repaid' => $repaid, 'missing' => array_keys($missing)];
    }
}
