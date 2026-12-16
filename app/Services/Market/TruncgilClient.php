<?php

namespace App\Services\Market;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use Carbon\CarbonImmutable;
use RuntimeException;

/** Trunçgil Finans: gram altın, dolar ve euro tek JSON yanıtında, anahtarsız (ADR 0034). */
final class TruncgilClient
{
    public const SOURCE = 'truncgil';

    private const KEYS = ['GRA' => MarketSymbol::Gold, 'USD' => MarketSymbol::Usd, 'EUR' => MarketSymbol::Eur];

    public function __construct(private MarketHttp $http) {}

    /** @return list<Quote> */
    public function fetch(): array
    {
        $data = json_decode($this->http->get((string) config('market.truncgil.url')), true, 8);
        $rates = is_array($data) ? ($data['data'] ?? null) : null;
        $time = is_array($data) && is_array($data['meta'] ?? null) ? ($data['meta']['updated_at'] ?? null) : null;
        $at = is_string($time) && preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/D', $time) === 1
            ? CarbonImmutable::createFromFormat('!Y-m-d H:i:s', $time, 'Europe/Istanbul')
            : null;
        if (! $at instanceof CarbonImmutable || ! is_array($rates)) {
            throw new RuntimeException('Trunçgil yanıtı beklenen biçimde değil.');
        }

        $quotes = [];
        foreach (self::KEYS as $name => $symbol) {
            $row = $rates[$name] ?? null;
            if (! is_array($row)) {
                continue;
            }
            $buy = DecimalText::toScaled($row['buying'] ?? null, 4);
            $sell = DecimalText::toScaled($row['selling'] ?? null, 4);
            if ($buy !== null && $sell !== null) {
                $quotes[] = new Quote($symbol, $buy, $sell, DecimalText::toScaled($row['change'] ?? null, 2), self::SOURCE, $at->utc());
            }
        }

        return $quotes;
    }
}
