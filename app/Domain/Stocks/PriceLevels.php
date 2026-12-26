<?php

namespace App\Domain\Stocks;

/** Kullanıcının bir hisseye yazdığı fiyat seviyeleri, bugünün lotuna çevrilmiş hâliyle (ADR 0080). */
final readonly class PriceLevels
{
    /** Ekrandaki sıra: yukarıdan aşağı. */
    public const NAMES = ['target', 'resistance', 'support', 'stop_loss'];

    /**
     * @param  array<string, int>  $prices  Yazılmış seviyeler, NAMES sırasıyla; TL'nin on binde biri.
     * @param  string  $setOn  Yazıldığı gün.
     * @param  bool  $converted  Yazıldıktan sonra bölünme olduğu için çevrildi mi?
     */
    private function __construct(public array $prices, public string $setOn, public bool $converted) {}

    /**
     * Seviyeler yazıldığı günün fiyatına göredir: sonraki bölünmeler son fiyat gibi onları da böler.
     *
     * @param  array<string, int|null>  $written
     * @param  list<StockEntry>  $splits  Hissenin bölünmeleri, gün sırasıyla.
     */
    public static function on(string $setOn, array $written, array $splits): self
    {
        $later = array_filter($splits, fn (StockEntry $split) => $split->day > $setOn);
        $prices = [];
        foreach (self::NAMES as $name) {
            if (($written[$name] ?? null) !== null) {
                $fine = array_reduce($later, LastPrice::split(...), $written[$name] * 1000);
                $prices[$name] = max(1, intdiv($fine + 500, 1000));
            }
        }

        return new self($prices, $setOn, $later !== []);
    }

    /** Fiyat bu seviyeyi geçti mi? Hedef ve zarar durdura değmek yeter; destek ve direnç aşılmalıdır. */
    public function crossed(string $name, int $price): bool
    {
        $level = $this->prices[$name] ?? null;

        return $level !== null && match ($name) {
            'target' => $price >= $level,
            'resistance' => $price > $level,
            'support' => $price < $level,
            default => $price <= $level,
        };
    }

    /**
     * Haber verilecek seviyeler. Zarar durdur geçildiyse destek, hedefe varıldıysa direnç ayrıca söylenmez.
     *
     * @return list<string>
     */
    public function alerts(int $price): array
    {
        $crossed = array_values(array_filter(self::NAMES, fn (string $name) => $this->crossed($name, $price)));

        return array_values(array_diff($crossed, in_array('target', $crossed, true) ? ['resistance'] : [], in_array('stop_loss', $crossed, true) ? ['support'] : []));
    }
}
