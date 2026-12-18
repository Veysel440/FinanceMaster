<?php

namespace App\Domain\Debt;

use InvalidArgumentException;

/**
 * Eşit taksitli kredinin ödeme planı (ADR 0043). Tutarlar kuruştur.
 *
 * Faiz oranı sorulmaz: kullanılan tutar, taksit ve sayıdan bulunur. Böylece
 * bankanın taksitine gömdüğü faiz ve vergiler birlikte, tek oranda görünür.
 *
 *   anapara = Σ taksit(k) / (1 + i)^k
 *
 * Kalan borç her taksitten sonra kapalı değerden tek tek yuvarlanır; yuvarlama
 * farkı birikmez. Anapara paylarının toplamı anaparaya, bütün payların toplamı
 * ödenecek tutara kuruşu kuruşuna eşittir. Hesap bcmath iledir.
 */
final class LoanSchedule
{
    public const MAX_COUNT = 360;

    private const SCALE = 40;

    public readonly int $last;

    /** Aylık oran; ondalık metin ("0.0425…"). */
    public readonly string $rate;

    /**
     * Taksit sayısı → kalan anapara; 0. sıra başlangıçtır.
     *
     * @var non-empty-list<int>
     */
    private array $balances;

    /** @param  int|null  $last  Son taksit diğerlerinden küçükse tutarı. */
    public function __construct(
        public readonly int $principal,
        public readonly int $installment,
        public readonly int $count,
        ?int $last = null,
    ) {
        $this->last = $last ?? $installment;
        if ($count < 1 || $count > self::MAX_COUNT || $principal < 1 || $installment < 1 || $this->last < 1 || $this->last > $installment) {
            throw new InvalidArgumentException('Geçersiz kredi planı.');
        }
        if ($this->total() < $principal) {
            throw new InvalidArgumentException('Ödenecek toplam, kredi tutarından az olamaz.');
        }
        $this->rate = $this->solveRate();
        $this->balances = $this->balances();
    }

    /** Ödenecek toplam. */
    public function total(): int
    {
        return $this->installment * ($this->count - 1) + $this->last;
    }

    /** $paid taksit ödendikten sonra kalan anapara. */
    public function balance(int $paid): int
    {
        return $this->balances[$paid] ?? throw new InvalidArgumentException("Geçersiz taksit: {$paid}/{$this->count}");
    }

    /** @return array{amount: int, principal: int, interest: int} $n. taksit (1'den başlar). */
    public function payment(int $n): array
    {
        if ($n < 1 || $n > $this->count) {
            throw new InvalidArgumentException("Geçersiz taksit: {$n}/{$this->count}");
        }
        $amount = $n === $this->count ? $this->last : $this->installment;
        $principal = $this->balances[$n - 1] - $this->balances[$n];

        return ['amount' => $amount, 'principal' => $principal, 'interest' => $amount - $principal];
    }

    /** $paid taksitten sonra ödenecek faiz ve vergi. */
    public function interestAfter(int $paid): int
    {
        return $paid >= $this->count ? 0 : $this->installment * ($this->count - 1 - $paid) + $this->last - $this->balance($paid);
    }

    /** Aylık oran, on binde bir (425 = %4,25). */
    public function basisPoints(): int
    {
        return (int) bcadd(bcmul($this->rate, '10000', 10), '0.5', 0);
    }

    /** $balance borcu aynı taksitle öder: süre kısalır, son taksit kalan kadardır. */
    public static function shorter(int $balance, string $rate, int $installment): self
    {
        $growth = bcadd('1', $rate, self::SCALE);
        $owed = bcmul((string) $balance, $growth, self::SCALE);
        for ($n = 1; bccomp($owed, (string) $installment, self::SCALE) > 0; $n++) {
            if ($n >= self::MAX_COUNT) {
                throw new InvalidArgumentException('Taksit borcu bitirmeye yetmiyor.');
            }
            $owed = bcmul(bcsub($owed, (string) $installment, self::SCALE), $growth, self::SCALE);
        }

        return new self($balance, $installment, $n, max(1, (int) bcadd($owed, '0.5', 0)));
    }

    /** $balance borcu aynı sürede öder: taksit düşer. */
    public static function lighter(int $balance, string $rate, int $count): self
    {
        if (bccomp($rate, '0', self::SCALE) === 0) {
            $exact = bcdiv((string) $balance, (string) $count, self::SCALE);
        } else {
            $exact = bcdiv(bcmul((string) $balance, $rate, self::SCALE), bcsub('1', self::power(self::discount($rate), $count), self::SCALE), self::SCALE);
        }
        $installment = (int) bcadd($exact, '0', 0);
        if (bccomp($exact, (string) $installment, self::SCALE) > 0) {
            $installment++;
        }

        return self::shorter($balance, $rate, $installment);
    }

    private function solveRate(): string
    {
        if ($this->total() === $this->principal) {
            return '0';
        }
        $low = '0';
        $high = '1';
        if (bccomp($this->presentValue($high), (string) $this->principal, self::SCALE) > 0) {
            throw new InvalidArgumentException('Aylık oran %100 üstünde: tutarları kontrol et.');
        }
        for ($i = 0; $i < 64; $i++) {
            $mid = bcdiv(bcadd($low, $high, self::SCALE), '2', self::SCALE);
            if (bccomp($this->presentValue($mid), (string) $this->principal, self::SCALE) > 0) {
                $low = $mid;
            } else {
                $high = $mid;
            }
        }

        return $high;
    }

    private function presentValue(string $rate): string
    {
        $v = self::discount($rate);
        $before = self::power($v, $this->count - 1);
        $even = bcdiv(bcmul((string) $this->installment, bcsub('1', $before, self::SCALE), self::SCALE), $rate, self::SCALE);

        return bcadd($even, bcmul((string) $this->last, bcmul($before, $v, self::SCALE), self::SCALE), self::SCALE);
    }

    /** @return non-empty-list<int> */
    private function balances(): array
    {
        // Sondan başa: kalan borç, gelecek taksitlerin bugünkü değeridir.
        $v = self::discount($this->rate);
        $exact = [];
        $value = '0';
        for ($n = $this->count; $n >= 1; $n--) {
            $value = bcmul(bcadd($value, (string) ($n === $this->count ? $this->last : $this->installment), self::SCALE), $v, self::SCALE);
            $exact[$n - 1] = (int) bcadd($value, '0.5', 0);
        }

        $balances = [$this->principal];
        for ($n = 1; $n < $this->count; $n++) {
            // Yuvarlama yüzünden anapara payı taksiti aşmasın, borç da artmasın.
            $balances[] = min($balances[$n - 1], max($exact[$n], $balances[$n - 1] - $this->installment));
        }
        $balances[] = 0;

        return $balances;
    }

    private static function discount(string $rate): string
    {
        return bcdiv('1', bcadd('1', $rate, self::SCALE), self::SCALE);
    }

    private static function power(string $base, int $exponent): string
    {
        // bcpow ara çarpımlarda ölçeği büyütür; kareleme burada sabit ölçekle yapılır.
        $result = '1';
        for (; $exponent > 0; $exponent >>= 1) {
            if (($exponent & 1) === 1) {
                $result = bcmul($result, $base, self::SCALE);
            }
            $base = bcmul($base, $base, self::SCALE);
        }

        return $result;
    }
}
