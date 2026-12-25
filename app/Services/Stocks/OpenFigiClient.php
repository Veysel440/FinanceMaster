<?php

namespace App\Services\Stocks;

use App\Services\Market\MarketHttp;
use Illuminate\Support\Sleep;
use RuntimeException;

/** OpenFIGI: Borsa İstanbul'daki hisselerin kodu ve adı, anahtarsız (ADR 0077). Fiyat vermez. */
final class OpenFigiClient
{
    private const URL = 'https://api.openfigi.com/v3/filter';

    /** Borsa İstanbul'un kaynaktaki kodu. */
    private const EXCHANGE = 'TI';

    private const KINDS = [
        'share' => ['securityType2' => 'Common Stock'],
        'reit' => ['securityType2' => 'REIT'],
        'fund' => ['securityType' => 'Closed-End Fund'],
    ];

    /** Anahtarsız sınır dakikada 5 istektir. */
    private const PAUSE_SECONDS = 13;

    /** Tür başına; bugün en kalabalığı 7 sayfadır. */
    private const MAX_PAGES = 30;

    public function __construct(private MarketHttp $http) {}

    /**
     * Listenin tamamı; bir sayfası bile eksikse istisna.
     *
     * @return array<string, array{figi: string, code: string, name: string, kind: string}> figi => hisse
     */
    public function fetch(): array
    {
        $found = [];
        foreach (self::KINDS as $kind => $filter) {
            $received = 0;
            $next = null;
            for ($page = 1; $page === 1 || $next !== null; $page++) {
                if ($page > self::MAX_PAGES) {
                    throw new RuntimeException("OpenFIGI listesi bitmiyor ({$kind}).");
                }
                if ($page > 1 || $found !== []) {
                    Sleep::for(self::PAUSE_SECONDS)->seconds();
                }
                [$rows, $total, $next] = $this->page([...$filter, ...($next === null ? [] : ['start' => $next])]);
                $received += count($rows);
                foreach ($rows as $row) {
                    $found[$row['figi']] = [...$row, 'kind' => $kind];
                }
            }
            if ($received !== $total) {
                throw new RuntimeException("OpenFIGI listesi eksik geldi ({$kind}: {$received}/{$total}).");
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $filter
     * @return array{list<array{figi: string, code: string, name: string}>, int, string|null}
     */
    private function page(array $filter): array
    {
        $data = json_decode($this->http->postJson(self::URL, ['exchCode' => self::EXCHANGE, ...$filter], 15), true, 8);
        if (! is_array($data) || ! is_array($data['data'] ?? null) || ! is_int($data['total'] ?? null)) {
            throw new RuntimeException('OpenFIGI yanıtı beklenen biçimde değil.');
        }

        $rows = [];
        foreach ($data['data'] as $row) {
            [$figi, $code, $name] = is_array($row) ? [$row['figi'] ?? null, $row['ticker'] ?? null, $row['name'] ?? null] : [null, null, null];
            if (! is_string($figi) || preg_match('/^[A-Z0-9]{12}$/D', $figi) !== 1 || ! is_string($code) || ! is_string($name)) {
                throw new RuntimeException('OpenFIGI yanıtı beklenen biçimde değil.');
            }
            $rows[] = ['figi' => $figi, 'code' => $code, 'name' => mb_substr(trim($name), 0, 64)];
        }
        $next = $data['next'] ?? null;

        return [$rows, $data['total'], is_string($next) && $next !== '' ? $next : null];
    }
}
