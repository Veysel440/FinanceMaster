<?php

namespace App\Services\Inflation;

use App\Domain\Inflation\CpiGroup;
use App\Support\BusinessDate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Resmî TÜFE aylık değişim oranları (ADR 0028): doğrulama, yazma ve okuma.
 *
 * Veri herkes için ortaktır ve ayda bir değişir: okuma önbellekten yapılır.
 * Her yazma sürüm numarasını değiştirir; eski önbellek kendiliğinden düşer.
 */
final class CpiRates
{
    private const VERSION_KEY = 'cpi:version';

    public const MIN_CHANGE = -50.0;

    public const MAX_CHANGE = 100.0;

    /**
     * Gruba ve aya göre oranlar (yüzde) ve genel endeksin son ayı.
     *
     * @return array{latest: string|null, rates: array<string, array<string, float>>}
     */
    public function all(): array
    {
        return Cache::remember('cpi:rates:'.$this->version(), now()->addDay(), function () {
            $rates = [];
            foreach (DB::table('cpi_rates')->orderBy('period')->get(['group', 'period', 'monthly_change']) as $row) {
                $rates[$row->group][substr((string) $row->period, 0, 7)] = (float) $row->monthly_change;
            }
            $general = $rates[CpiGroup::General->value] ?? [];

            return ['latest' => $general === [] ? null : (string) array_key_last($general), 'rates' => $rates];
        });
    }

    /**
     * Önbellek sürümü: her yazmada artar. Türetilmiş önbellekler (hesap
     * penceresi gibi) anahtarlarına bunu katar ve yazmayla birlikte düşer.
     */
    public function version(): int
    {
        return (int) Cache::get(self::VERSION_KEY, 0);
    }

    /**
     * Satırı denetler; geçerliyse null, değilse Türkçe hata metni döner.
     * Dönem 2000-01 ile içinde bulunulan ay arasında olmalıdır.
     */
    public static function invalid(mixed $group, mixed $period, mixed $change): ?string
    {
        if (! is_string($group) || CpiGroup::tryFrom($group) === null) {
            return 'bilinmeyen grup';
        }
        if (! is_string($period) || preg_match('/^(\d{4})-(0[1-9]|1[0-2])$/D', $period) !== 1) {
            return 'dönem YYYY-AA biçiminde olmalı';
        }
        if ($period < '2000-01' || $period > BusinessDate::today()->format('Y-m')) {
            return 'dönem 2000-01 ile bu ay arasında olmalı';
        }
        if (is_string($change)) {
            $change = str_replace(',', '.', trim($change));
        }
        if (! is_numeric($change)) {
            return 'oran sayı olmalı';
        }
        $value = (float) $change;
        if (! is_finite($value) || $value < self::MIN_CHANGE || $value > self::MAX_CHANGE) {
            return 'oran -50 ile 100 arasında olmalı';
        }

        return null;
    }

    /**
     * Geçerli satırları yazar: yeni ya da değeri değişen satırlar eklenir ya
     * da güncellenir, aynı kalanlara dokunulmaz. Hiçbir şey değişmediyse
     * önbellek sürümü de artmaz; EVDS her gün aynı ayları getirse de
     * kullanıcıların hesap önbelleği boşa düşmez.
     *
     * @param  list<array{group: string, period: string, monthly_change: float|int|string}>  $rows
     * @return int Yazılan (yeni ya da değişen) satır sayısı
     */
    public function store(array $rows, string $source): int
    {
        if ($rows === []) {
            return 0;
        }
        $now = now();
        $records = [];
        foreach ($rows as $r) {
            $records[$r['group'].'|'.$r['period']] = [
                'group' => $r['group'],
                'period' => $r['period'].'-01',
                'monthly_change' => round((float) str_replace(',', '.', (string) $r['monthly_change']), 4),
                'source' => $source,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $periods = array_column($records, 'period');
        $existing = DB::table('cpi_rates')
            ->whereBetween('period', [min($periods), max($periods)])
            ->get(['group', 'period', 'monthly_change']);
        foreach ($existing as $e) {
            $key = $e->group.'|'.substr((string) $e->period, 0, 7);
            if (isset($records[$key]) && round((float) $e->monthly_change, 4) === $records[$key]['monthly_change']) {
                unset($records[$key]);
            }
        }
        if ($records === []) {
            return 0;
        }

        DB::transaction(function () use ($records) {
            foreach (array_chunk(array_values($records), 500) as $chunk) {
                DB::table('cpi_rates')->upsert($chunk, ['group', 'period'], ['monthly_change', 'source', 'updated_at']);
            }
        });
        $this->bump();

        return count($records);
    }

    /**
     * Sürümü atomik artırır: aynı anda iki yazma olsa da her biri yeni bir
     * sürüm alır ve eski önbellek okunmaz (oku-artır-yaz yarışı yok).
     */
    private function bump(): void
    {
        Cache::add(self::VERSION_KEY, 0);
        Cache::increment(self::VERSION_KEY);
    }
}
