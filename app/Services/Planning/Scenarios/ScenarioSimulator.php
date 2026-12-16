<?php

namespace App\Services\Planning\Scenarios;

use App\Models\ScenarioChange;
use Carbon\CarbonImmutable;

/**
 * Senaryo hesabı (ADR 0035). Nakit akışı tahmini (CashflowForecast) bir kez
 * çıkarılır; değişiklikler onun üstüne yalnızca fark olarak biner:
 *
 *   senaryo(g) = tahmin(g) + Σ nakit farkı(≤ g) − Σ günlük harcama farkı(≤ g)
 *
 * - Günler tam sayı ofsettir (0 = bugün); farklar güne yazılır, tek geçişte
 *   toplanır. Maliyet gün + kalem × değişiklik kadardır.
 * - Aynı kurala birden çok değişiklik uygulanabilir (önce zam, sonra ara).
 *   Başlangıç sırasıyla üst üste biner; her değişikliğin etkisi bir öncekinin
 *   sonucuna göre ölçülür. Böylece etkilerin toplamı tam olarak senaryo ile
 *   plan arasındaki farktır, hiçbir kuruş iki kez sayılmaz.
 * - Bütün tutarlar tam sayı kuruştur.
 */
final class ScenarioSimulator
{
    /** Yüzdeler üst üste binince tam sayı taşmasın: doğrulamadaki en büyük tutar. */
    private const MAX_MINOR = 99_999_999_999;

    /**
     * @param  array{daily_variable_minor: array{low: int, expected: int, high: int}, points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, items: list<array{date: string, rule_id: int|null, type: string, amount_minor: int}>}  $forecast
     * @param  iterable<ScenarioChange>  $changes
     * @return array{points: list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>, end_minor: int, diff_minor: int, lowest: array{date: string, minor: int}, first_negative: string|null, verdict: 'ok'|'tight'|'short', effects: array<int, int>, limits: array<int, array{max_minor: int, earliest: string|null}>}
     */
    public static function run(array $forecast, iterable $changes, CarbonImmutable $today): array
    {
        $base = $forecast['points'];
        $days = count($base) - 1;
        $offset = fn (CarbonImmutable $date): int => (int) $today->diffInDays($date, false);
        $dayOf = array_flip(array_column($base, 'date'));

        $steps = self::ordered($changes, $offset);
        $effects = [];
        $cash = array_fill(0, $days + 1, 0);
        $byRule = [];
        $spending = [];
        /** @var array<int, list<int>> $paidOn Değişiklik → ödendiği günler. */
        $paidOn = [];

        foreach ($steps as $step) {
            $id = $step['id'];
            $change = $step['change'];
            $effects[$id] = 0;

            if ($step['sign'] !== 0) {
                $signed = $step['sign'] * (int) $change->amount_minor;
                $paidOn[$id] = self::paymentDays($change, $step['from'], $days, $offset);
                foreach ($paidOn[$id] as $day) {
                    $cash[$day] += $signed;
                    $effects[$id] += $signed;
                }
            } elseif ($change->kind === ChangeKind::Spending) {
                $spending[] = $step;
            } elseif ($change->recurring_rule_id !== null) {
                $byRule[$change->recurring_rule_id][] = $step;
            }
        }

        foreach ($forecast['items'] as $item) {
            if ($item['rule_id'] === null || ! isset($byRule[$item['rule_id']])) {
                continue;
            }
            $day = $dayOf[$item['date']];
            $direction = $item['type'] === 'income' ? 1 : -1;
            $amount = $item['amount_minor'];
            foreach ($byRule[$item['rule_id']] as $step) {
                if ($day < $step['from'] || $day >= $step['until']) {
                    continue;
                }
                $new = self::apply($step, $amount);
                $cash[$day] += $direction * ($new - $amount);
                $effects[$step['id']] += $direction * ($new - $amount);
                $amount = $new;
            }
        }

        // Günlük harcama yalnızca bir değişikliğin başladığı ya da bittiği gün
        // değişir: sınırlar arasında oran sabittir, her gün yeniden hesaplanmaz.
        $rates = $forecast['daily_variable_minor'];
        $bounds = [];
        foreach ($spending as $step) {
            $bounds[max(1, $step['from'])] = true;
            $bounds[max(1, $step['until'])] = true;
        }
        $saving = ['low' => 0, 'expected' => 0, 'high' => 0];
        $perChange = [];

        $points = [];
        $running = 0;
        $saved = $saving;
        foreach ($base as $day => $point) {
            $running += $cash[$day];
            // 0. günün harcaması bakiyeye girmiş sayılır (CashflowForecast ile aynı).
            if (isset($bounds[$day])) {
                foreach ($saving as $key => $_) {
                    $rate = $rates[$key];
                    $shares = [];
                    foreach ($spending as $step) {
                        if ($day >= $step['from'] && $day < $step['until']) {
                            $new = self::apply($step, $rate);
                            $shares[$step['id']] = $rate - $new;
                            $rate = $new;
                        }
                    }
                    $saving[$key] = $rates[$key] - $rate;
                    if ($key === 'expected') {
                        $perChange = $shares;
                    }
                }
            }
            foreach ($perChange as $id => $share) {
                $effects[$id] += $share;
            }
            $saved['low'] += $saving['low'];
            $saved['expected'] += $saving['expected'];
            $saved['high'] += $saving['high'];
            $points[] = [
                'date' => $point['date'],
                'expected_minor' => $point['expected_minor'] + $running + $saved['expected'],
                // Kötümser çizgi yüksek harcamayla, iyimser çizgi düşük harcamayla iner.
                'low_minor' => $point['low_minor'] + $running + $saved['high'],
                'high_minor' => $point['high_minor'] + $running + $saved['low'],
            ];
        }

        $limits = [];
        foreach ($steps as $step) {
            if ($step['sign'] === -1 && $paidOn[$step['id']] !== []) {
                $limits[$step['id']] = self::limits($points, (int) $step['change']->amount_minor, $paidOn[$step['id']], $step['change']->kind->isOnce());
            }
        }

        return [
            'points' => $points,
            'end_minor' => $points[$days]['expected_minor'],
            'diff_minor' => $points[$days]['expected_minor'] - $base[$days]['expected_minor'],
            ...self::outlook($points),
            'effects' => $effects,
            'limits' => $limits,
        ];
    }

    /**
     * Bir bakiye çizgisinin özeti: en düşük nokta, ilk eksi gün ve sonuç.
     * ok: kötümser çizgi bile sıfırın altına inmez; tight: yalnızca kötümser
     * çizgi iner; short: beklenen çizgi iner.
     *
     * @param  list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>  $points
     * @return array{lowest: array{date: string, minor: int}, first_negative: string|null, verdict: 'ok'|'tight'|'short'}
     */
    public static function outlook(array $points): array
    {
        $lowest = ['date' => $points[0]['date'], 'minor' => $points[0]['expected_minor']];
        $firstNegative = null;
        $worst = $points[0]['low_minor'];
        foreach ($points as $point) {
            if ($point['expected_minor'] < $lowest['minor']) {
                $lowest = ['date' => $point['date'], 'minor' => $point['expected_minor']];
            }
            if ($firstNegative === null && $point['expected_minor'] < 0) {
                $firstNegative = $point['date'];
            }
            $worst = min($worst, $point['low_minor']);
        }

        return [
            'lowest' => $lowest,
            'first_negative' => $firstNegative,
            'verdict' => $firstNegative !== null ? 'short' : ($worst < 0 ? 'tight' : 'ok'),
        ];
    }

    /**
     * Giderin, bakiyeyi dönem sonuna kadar eksiye düşürmeyen sınırları.
     * Çizgiden önce giderin kendisi çıkarılır (L), sonra:
     *
     * - max: n. ödemeden sonraki her gün n ödeme düşülmüş olur; en çok
     *   min ⌊L(g) / n(g)⌋ ödenebilir.
     * - earliest (tek seferlik): g günü ödenebilmesi için g ve sonrasındaki
     *   bütün L'ler tutara yetmelidir. Koşul g ilerledikçe yalnızca gevşer;
     *   sondan geriye ilk yetmeyen günün ertesi cevaptır (tek geçiş).
     *
     * @param  list<array{date: string, expected_minor: int, low_minor: int, high_minor: int}>  $points
     * @param  non-empty-list<int>  $paidOn
     * @return array{max_minor: int, earliest: string|null}
     */
    private static function limits(array $points, int $amount, array $paidOn, bool $once): array
    {
        $count = array_count_values($paidOn);
        $paid = 0;
        $max = null;
        $without = [];
        foreach ($points as $day => $point) {
            $paid += $count[$day] ?? 0;
            $without[$day] = $point['expected_minor'] + $paid * $amount;
            if ($paid > 0) {
                $room = $without[$day] <= 0 ? 0 : intdiv($without[$day], $paid);
                $max = $max === null ? $room : min($max, $room);
            }
        }

        $earliest = null;
        if ($once) {
            for ($day = count($points) - 1; $day >= 0 && $without[$day] >= $amount; $day--) {
                $earliest = $points[$day]['date'];
            }
        }

        return ['max_minor' => (int) $max, 'earliest' => $earliest];
    }

    /**
     * Değişiklikten sonraki tutar; hep 0 ile MAX_MINOR arasında.
     *
     * @param  array{set: int|null, percent: int, ...}  $step
     */
    private static function apply(array $step, int $amount): int
    {
        // Yüzde: yarım kuruş yukarı yuvarlanır.
        return max(0, min(self::MAX_MINOR, $step['set'] ?? intdiv($amount * (100 + $step['percent']) + 50, 100)));
    }

    /**
     * Yeni gelir/giderin dönem içindeki ödeme günleri. Geçmişte kalan ödemeler
     * sayılmaz: olduysa bakiyeye zaten girmiştir.
     *
     * @param  callable(CarbonImmutable): int  $offset
     * @return list<int>
     */
    private static function paymentDays(ScenarioChange $change, int $from, int $days, callable $offset): array
    {
        if ($change->kind->isOnce()) {
            return $from >= 0 && $from <= $days ? [$from] : [];
        }

        $paid = [];
        for ($n = 0; $change->months === null || $n < $change->months; $n++) {
            $day = $offset($change->starts_on->addMonthsNoOverflow($n));
            if ($day > $days) {
                break;
            }
            if ($day >= 0) {
                $paid[] = $day;
            }
        }

        return $paid;
    }

    /**
     * Değişiklikler başlangıç gününe, aynı günde eklenme sırasına göre. Sık
     * okunan alanlar düz değere çevrilir: model erişimi iç döngüde pahalıdır.
     *
     * @param  iterable<ScenarioChange>  $changes
     * @param  callable(CarbonImmutable): int  $offset
     * @return list<array{id: int, change: ScenarioChange, from: int, until: int, sign: int, set: int|null, percent: int}>
     */
    private static function ordered(iterable $changes, callable $offset): array
    {
        $steps = [];
        foreach ($changes as $change) {
            $steps[] = [
                'id' => $change->id,
                'change' => $change,
                'from' => $offset($change->starts_on),
                'until' => $change->months === null ? PHP_INT_MAX : $offset($change->starts_on->addMonthsNoOverflow($change->months)),
                'sign' => $change->kind->sign(),
                // Kuralın alacağı sabit tutar; null ise yüzde uygulanır.
                'set' => match ($change->kind) {
                    ChangeKind::RuleStop => 0,
                    ChangeKind::RuleAmount => (int) $change->amount_minor,
                    default => null,
                },
                'percent' => (int) $change->percent,
            ];
        }
        usort($steps, fn ($a, $b) => [$a['from'], $a['id']] <=> [$b['from'], $b['id']]);

        return $steps;
    }
}
