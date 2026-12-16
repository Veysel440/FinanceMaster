<?php

namespace App\Services\Market;

use App\Domain\Market\DecimalText;
use App\Domain\Market\MarketSymbol;
use App\Domain\Market\Quote;
use Carbon\CarbonImmutable;
use RuntimeException;
use UnexpectedValueException;

/**
 * TCMB'nin günlük gösterge kuru: yedek kaynak, yalnızca dövizler.
 * Belge XML çözümleyiciye verilmez (varlık genişletme yüzeyi yok); gereken
 * alanlar düz desenle okunur. Bülten iş günleri 15:30'da yayımlanır.
 */
final class TcmbClient
{
    public const SOURCE = 'tcmb';

    /** TLS el sıkışması 3–9 saniye sürebiliyor. Yalnızca zamanlanmış görevler çağırır, sayfa beklemez. */
    private const PATIENCE = 20;

    public function __construct(private MarketHttp $http) {}

    /** @return list<Quote> */
    public function fetch(): array
    {
        return $this->parse($this->http->get((string) config('market.tcmb.url'), self::PATIENCE));
    }

    /**
     * Geçmiş bir günün bülteni; tatilse null (arşivde dosya yoktur).
     *
     * @return list<Quote>|null
     */
    public function archive(CarbonImmutable $day): ?array
    {
        try {
            $body = $this->http->get(sprintf((string) config('market.tcmb.archive_url'), $day->format('Ym'), $day->format('dmY')), self::PATIENCE);
        } catch (RuntimeException $e) {
            if ($e->getCode() === 404) {
                return null;
            }
            throw $e;
        }

        $now = CarbonImmutable::now();

        return array_values(array_filter($this->parse($body), fn (Quote $q) => $q->isSane($now)));
    }

    /** @return list<Quote> */
    private function parse(string $body): array
    {
        $at = preg_match('/<Tarih_Date\s[^>]*?\bTarih="(\d\d\.\d\d\.\d{4})"/', $body, $m) === 1
            ? CarbonImmutable::createFromFormat('!d.m.Y H:i', $m[1].' 15:30', 'Europe/Istanbul')
            : null;
        if (! $at instanceof CarbonImmutable) {
            throw new UnexpectedValueException('TCMB yanıtı beklenen biçimde değil.');
        }

        $quotes = [];
        foreach (array_filter(MarketSymbol::cases(), fn (MarketSymbol $s) => $s->isCurrency()) as $symbol) {
            $code = $symbol->sourceKey();
            if (preg_match('/<Currency\s[^>]*?\bCurrencyCode="'.$code.'"[^>]*>(.*?)<\/Currency>/s', $body, $block) !== 1
                || ! str_contains($block[1], '<Unit>1</Unit>')) {
                continue;
            }
            $buy = $this->field($block[1], 'ForexBuying');
            $sell = $this->field($block[1], 'ForexSelling');
            if ($buy !== null && $sell !== null) {
                $quotes[] = new Quote($symbol, $buy, $sell, null, self::SOURCE, $at->utc());
            }
        }

        return $quotes;
    }

    private function field(string $block, string $tag): ?int
    {
        return preg_match("/<{$tag}>([\\d.]+)<\\/{$tag}>/", $block, $m) === 1 ? DecimalText::toScaled($m[1], 4) : null;
    }
}
