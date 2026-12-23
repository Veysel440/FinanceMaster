<?php

namespace App\Domain\Money;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Para birimiyle birlikte, en küçük birim cinsinden tam sayı tutar.
 *
 * Kayan nokta hiç kullanılmaz: "0.1 + 0.2" gibi yuvarlama hataları oluşmaz.
 * Farklı para birimindeki tutarlarla işlem CurrencyMismatch fırlatır;
 * kur bilinmeden toplamak sessizce yanlış sonuç üretirdi.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(
        public int $minor,
        public Currency $currency,
    ) {}

    public static function ofMinor(int $minor, Currency $currency): self
    {
        return new self($minor, $currency);
    }

    public static function zero(Currency $currency): self
    {
        return new self(0, $currency);
    }

    /** "1250.5", "1250.50", 1250, 1250.5 → 125050 alt birim. */
    public static function of(int|float|string $amount, Currency $currency): self
    {
        return new self(self::parseMinor($amount), $currency);
    }

    /**
     * Ondalık tutarı alt birime çevirir. En fazla iki ondalık basamak kabul eder;
     * fazlası yuvarlanmaz, reddedilir (doğrulama katmanı zaten engeller).
     */
    public static function parseMinor(int|float|string $amount): int
    {
        if (is_int($amount)) {
            return $amount * 100;
        }

        // JSON'dan gelen 150.5 gibi sayılar metne çevrilip aynı yoldan geçer.
        $text = is_float($amount) ? rtrim(rtrim(sprintf('%.6F', $amount), '0'), '.') : trim($amount);

        // "+5", ".5" ve "5." doğrulamadan (numeric, decimal:0,2) geçer; burada da okunur.
        if (! preg_match('/^([+-])?(?=\.?\d)(\d*)(?:\.(\d{0,2}))?$/', $text, $m)) {
            throw new InvalidArgumentException("Geçersiz tutar: {$text}");
        }

        $minor = (int) $m[2] * 100 + (int) str_pad($m[3] ?? '0', 2, '0');

        return $m[1] === '-' ? -$minor : $minor;
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor + $other->minor, $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->minor - $other->minor, $this->currency);
    }

    public function negate(): self
    {
        return new self(-$this->minor, $this->currency);
    }

    public function abs(): self
    {
        return new self(abs($this->minor), $this->currency);
    }

    public function compare(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->minor <=> $other->minor;
    }

    public function isZero(): bool
    {
        return $this->minor === 0;
    }

    public function isNegative(): bool
    {
        return $this->minor < 0;
    }

    public function isPositive(): bool
    {
        return $this->minor > 0;
    }

    /**
     * Bu tutar $whole tutarının yüzde kaçı; iki basamak, aşağı yuvarlanır ("79.99").
     * Aşağı yuvarlama, %79,999'luk harcamanın %80 eşiğini tetiklemesini önler.
     */
    public function percentOf(self $whole): string
    {
        $this->assertSameCurrency($whole);

        if ($whole->minor <= 0) {
            return '0.00';
        }

        $hundredths = intdiv($this->minor * 10000, $whole->minor);
        $sign = $hundredths < 0 ? '-' : '';
        $hundredths = abs($hundredths);

        return $sign.intdiv($hundredths, 100).'.'.str_pad((string) ($hundredths % 100), 2, '0', STR_PAD_LEFT);
    }

    /** API ve günlükler için kayıpsız ondalık metin: "1250.50", "-12.05". */
    public function toDecimal(): string
    {
        $abs = abs($this->minor);
        $per = $this->currency->minorPerUnit();

        return ($this->minor < 0 ? '-' : '').intdiv($abs, $per).'.'.str_pad((string) ($abs % $per), 2, '0', STR_PAD_LEFT);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->minor === $other->minor;
    }

    public function __toString(): string
    {
        return $this->toDecimal().' '.$this->currency->value;
    }

    /** @return array{amount: string, currency: string} */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->toDecimal(), 'currency' => $this->currency->value];
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
