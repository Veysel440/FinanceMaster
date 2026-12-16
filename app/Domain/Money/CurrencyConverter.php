<?php

namespace App\Domain\Money;

/**
 * TL karşılığı bilinen para birimleri arasında çeviri. Kurlar TL'nin on binde
 * biridir (51,3144 = 513144). Tam sayı aritmetiği: çarpım, 64 bite sığsın diye
 * bölüm ve kalan olarak ikiye ayrılır; sonuç yarım yukarı (mutlak değerce) yuvarlanır.
 */
final readonly class CurrencyConverter
{
    private const UNIT = 10_000;

    /** @param  array<string, int>  $rates  Birim → TL karşılığı; TRY yazılmaz. */
    public function __construct(private array $rates) {}

    public function knows(string $currency): bool
    {
        return $currency === Currency::TRY->value || ($this->rates[$currency] ?? 0) > 0;
    }

    /** Kurlardan biri bilinmiyorsa null. */
    public function convert(int $minor, string $from, string $to): ?int
    {
        if ($from === $to) {
            return $minor;
        }
        if (! $this->knows($from) || ! $this->knows($to)) {
            return null;
        }

        $multiply = $this->rates[$from] ?? self::UNIT;
        $divide = $this->rates[$to] ?? self::UNIT;
        $abs = abs($minor);
        $value = intdiv($abs, $divide) * $multiply + intdiv(($abs % $divide) * $multiply * 2 + $divide, $divide * 2);

        return $minor < 0 ? -$value : $value;
    }
}
