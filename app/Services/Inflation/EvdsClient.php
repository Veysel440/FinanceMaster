<?php

namespace App\Services\Inflation;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TCMB EVDS'den TÜFE endekslerini çeker ve aylık değişim oranına çevirir
 * (ADR 0028).
 *
 * Endeks seviyesi istenir, oran burada hesaplanır: aynı serinin ardışık iki
 * ayı varsa (I_t / I_t-1 − 1) × 100. Farklı baz yılları birbirine bölünmez.
 * Anahtar yalnızca istek başlığında gider; hata mesajlarına ve günlüğe
 * yazılmaz.
 */
final class EvdsClient
{
    /**
     * @return array{rows: list<array{group: string, period: string, monthly_change: float}>, skipped: int}
     */
    public function fetch(CarbonImmutable $today): array
    {
        $key = (string) config('inflation.evds.key');
        $url = (string) config('inflation.evds.url');
        if (! str_starts_with($url, 'https://')) {
            throw new RuntimeException('EVDS adresi https ile başlamalı.');
        }

        // Oran için seçilen ilk aydan bir önceki ayın endeksi de gerekir.
        $months = (int) config('inflation.evds.months', 14);
        $start = $today->startOfMonth()->subMonthsNoOverflow($months);
        $end = $today->startOfMonth();

        /** @var array<string, list<array{code: string, from: string, to: string|null}>> $config */
        $config = config('inflation.evds.series', []);
        $codes = [];
        foreach ($config as $group => $series) {
            foreach ($series as $s) {
                if (preg_match('/^[A-Z0-9_.]{3,40}$/D', $s['code']) === 1) {
                    $codes[$s['code']] = true;
                }
            }
        }
        if ($codes === []) {
            return ['rows' => [], 'skipped' => 0];
        }

        $response = Http::withHeaders(['key' => $key])
            ->accept('application/json')
            ->timeout((int) config('inflation.evds.timeout', 15))
            ->retry(2, 1000, throw: false)
            ->get(rtrim($url, '/').'/series='.implode('-', array_keys($codes))
                .'&startDate='.$start->format('d-m-Y').'&endDate='.$end->format('d-m-Y').'&type=json');

        if (! $response->successful()) {
            throw new RuntimeException('EVDS yanıtı başarısız: HTTP '.$response->status());
        }
        $items = $response->json('items');
        if (! is_array($items)) {
            throw new RuntimeException('EVDS yanıtı beklenen biçimde değil.');
        }

        $levels = $this->levels($items, array_keys($codes));

        $rows = [];
        $skipped = 0;
        foreach ($config as $group => $series) {
            foreach ($series as $s) {
                foreach ($levels[$s['code']] ?? [] as $period => $value) {
                    if ($period < $s['from'] || ($s['to'] !== null && $period > $s['to'])) {
                        continue;
                    }
                    $previous = $levels[$s['code']][CarbonImmutable::parse($period.'-01')->subMonthNoOverflow()->format('Y-m')] ?? null;
                    if ($previous === null) {   // levels() yalnızca pozitif endeks tutar
                        continue;
                    }
                    $change = round(($value / $previous - 1) * 100, 4);
                    if (CpiRates::invalid($group, $period, $change) !== null) {
                        $skipped++;

                        continue;
                    }
                    $rows[$group.'|'.$period] = ['group' => $group, 'period' => $period, 'monthly_change' => $change];
                }
            }
        }

        return ['rows' => array_values($rows), 'skipped' => $skipped];
    }

    /**
     * EVDS satırları: {"Tarih": "2026-1", "TP_FG_J0": "3021.45", ...}.
     *
     * @param  array<mixed>  $items
     * @param  list<string>  $codes
     * @return array<string, array<string, float>>
     */
    private function levels(array $items, array $codes): array
    {
        $levels = [];
        foreach ($items as $item) {
            if (! is_array($item) || ! is_string($item['Tarih'] ?? null)) {
                continue;
            }
            $period = $this->period($item['Tarih']);
            if ($period === null) {
                continue;
            }
            foreach ($codes as $code) {
                $raw = $item[str_replace('.', '_', $code)] ?? null;
                if (is_string($raw)) {
                    $raw = str_replace(',', '.', trim($raw));
                }
                if (is_numeric($raw) && (float) $raw > 0) {
                    $levels[$code][$period] = (float) $raw;
                }
            }
        }
        foreach ($levels as &$series) {
            ksort($series);
        }

        return $levels;
    }

    /** "2026-1", "2026-01" ya da "01-2026" → "2026-01". */
    private function period(string $text): ?string
    {
        if (preg_match('/^(\d{4})-(\d{1,2})$/D', $text, $m) === 1) {
            [$year, $month] = [(int) $m[1], (int) $m[2]];
        } elseif (preg_match('/^(\d{1,2})-(\d{4})$/D', $text, $m) === 1) {
            [$year, $month] = [(int) $m[2], (int) $m[1]];
        } else {
            return null;
        }

        return $month >= 1 && $month <= 12 ? sprintf('%04d-%02d', $year, $month) : null;
    }
}
