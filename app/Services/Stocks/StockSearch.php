<?php

namespace App\Services\Stocks;

use App\Models\Stock;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Hisselerde kod ya da adla arama (ADR 0077). Süzme PHP'dedir: liste birkaç yüz
 * satırdır ve ascii sütunda "ş" ya da emoji veritabanı hatası verirdi.
 */
final class StockSearch
{
    /** Kaynaktaki adlar kısaltılmıştır; halk arasındaki adıyla bulunamayanların eksik kelimeleri. */
    private const ALSO_KNOWN_AS = [
        'DOHOL' => 'HOLDING',
        'EREGL' => 'ERDEMIR',
        'FROTO' => 'OTOSAN',
        'GARAN' => 'BBVA',
        'GUBRF' => 'GUBRETAS',
        'HALKB' => 'HALKBANK',
        'ISDMR' => 'ISDEMIR',
        'MPARK' => 'MEDICAL PARK',
        'QNBTR' => 'FINANSBANK',
        'SISE' => 'SISECAM',
        'TRALT' => 'KOZA ALTIN KOZAL',
        'TRMET' => 'KOZA KOZAA',
        'VAKBN' => 'VAKIFBANK',
    ];

    /**
     * @return Collection<int, Stock> En yakın eşleşme önce; arama boşsa bütün liste, kod sırasıyla.
     */
    public function find(string $query): Collection
    {
        $text = self::fold($query);
        // Bir kullanıcının elle eklediği hisseyi yalnızca kodunu tam yazan görür.
        $stocks = Stock::whereNotNull('live_code')
            ->where(fn ($q) => $q->whereNotNull('figi')->orWhere('live_code', $text))
            ->orderBy('live_code')->get();
        if ($text === '') {
            return trim($query) === '' ? $stocks : $stocks->take(0);
        }

        return $stocks
            ->map(fn (Stock $stock) => [$this->rank($stock, $text), $stock])
            ->filter(fn (array $hit) => $hit[0] !== null)
            ->sortBy(fn (array $hit) => $hit[0])
            ->map(fn (array $hit) => $hit[1])
            ->values()->toBase();
    }

    /**
     * Aranan şey bir hisse koduna benziyor ve listede yoksa eklenebilecek kod; değilse null.
     *
     * @param  Collection<int, Stock>  $found  Aynı aramanın sonucu.
     */
    public static function addable(string $query, Collection $found): ?string
    {
        $code = self::fold($query);

        return preg_match(Stock::CODE, $code) === 1 && $found->first()?->live_code !== $code ? $code : null;
    }

    /** Büyük harf, Türkçe harfsiz, kelimeler tek boşlukla ayrılmış: "Yapı  Kredi" → "YAPI KREDI". */
    public static function fold(string $text): string
    {
        return trim((string) preg_replace('/[^A-Z0-9]+/', ' ', Str::upper(Str::ascii($text))));
    }

    /** Küçük olan daha yakındır; eşleşmiyorsa null. */
    private function rank(Stock $stock, string $text): ?int
    {
        $code = (string) $stock->live_code;
        if ($code === $text) {
            return 0;
        }
        if (str_starts_with($code, $text)) {
            return 1;
        }

        $name = ' '.self::fold($code.' '.$stock->name.' '.(self::ALSO_KNOWN_AS[$code] ?? ''));
        $words = explode(' ', $text);

        return match (true) {
            Str::containsAll($name, array_map(fn (string $word) => ' '.$word, $words)) => 2,
            strlen($text) > 2 && Str::containsAll($name, $words) => 3,
            default => null,
        };
    }
}
