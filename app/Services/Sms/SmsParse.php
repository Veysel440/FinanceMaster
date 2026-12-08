<?php

namespace App\Services\Sms;

/**
 * Bir SMS'in çözümlenmiş hâli (ADR 0021). Hesap, kategori ve tarih gibi
 * kullanıcıya bağlı kararlar burada yoktur; onları SmsPreview verir.
 */
final class SmsParse
{
    public const PURCHASE = 'purchase';

    public const REFUND = 'refund';

    public const INCOMING = 'incoming';

    public const OUTGOING = 'outgoing';

    public const REVERSAL = 'reversal';

    public const DECLINED = 'declined';

    public const OTP = 'otp';

    public const INFO = 'info';

    public const CARD_PAYMENT = 'card_payment';

    public const CASH_WITHDRAWAL = 'cash_withdrawal';

    public const UNKNOWN = 'unknown';

    /** İşlem olarak yazılabilen sınıflar (belirsiz sınıfta türü kullanıcı seçer). */
    public const RECORDABLE = [self::PURCHASE, self::REFUND, self::INCOMING, self::OUTGOING, self::UNKNOWN];

    /** Kendiliğinden yok sayılan sınıflar. */
    public const IGNORED = [self::DECLINED, self::INFO, self::CARD_PAYMENT, self::CASH_WITHDRAWAL];

    /** Kalıp öğrenildiğinde saklanabilen sınıflar. */
    public const LEARNABLE = [self::PURCHASE, self::REFUND, self::INCOMING, self::OUTGOING];

    /**
     * @param  list<array{minor: int, currency: string, ambiguous: bool, excluded: bool, guessed: bool}>  $amounts  Metindeki tutarlar, sırasıyla.
     * @param  list<array{text: string, score: int}>  $groups  İşyeri adı adayları, sırasıyla.
     * @param  array{0: int, 1: int, 2: int|null}|null  $date  [gün, ay, yıl ya da null]
     */
    public function __construct(
        public string $class,
        public array $amounts,
        public ?int $amountIndex,
        public float $amountConfidence,
        public array $groups,
        public ?int $merchantIndex,
        public float $merchantConfidence,
        public float $classConfidence,
        public ?string $last4,
        public ?array $date,
        public ?int $installments,
        public string $shape,
        public bool $fromPattern = false,
    ) {}

    /** Sınıfın işlem türü; belirsiz ya da yok sayılan sınıfta null. */
    public function type(): ?string
    {
        return match ($this->class) {
            self::PURCHASE, self::OUTGOING => 'expense',
            self::REFUND, self::INCOMING => 'income',
            default => null,
        };
    }

    /** @return array{minor: int, currency: string, ambiguous: bool, excluded: bool, guessed: bool}|null */
    public function amount(): ?array
    {
        return $this->amountIndex === null ? null : $this->amounts[$this->amountIndex];
    }

    public function merchant(): ?string
    {
        return $this->merchantIndex === null ? null : $this->groups[$this->merchantIndex]['text'];
    }

    /**
     * Öğrenilmiş kalıbı uygular: kalıpta saklanan sıra numaraları bu SMS'te
     * de geçerliyse tahmin yerine onlar kullanılır.
     *
     * @param  array{merchant?: int|null, amount?: int|null, type?: string|null}  $roles
     */
    public function applyPattern(string $class, array $roles): void
    {
        if (! in_array($class, self::LEARNABLE, true)) {
            return;
        }
        $this->class = $class;
        $this->classConfidence = 1.0;

        $merchant = $roles['merchant'] ?? null;
        if (is_int($merchant) && isset($this->groups[$merchant])) {
            $this->merchantIndex = $merchant;
            $this->merchantConfidence = 1.0;
        }
        $amount = $roles['amount'] ?? null;
        if (is_int($amount) && isset($this->amounts[$amount])) {
            $this->amountIndex = $amount;
            $this->amountConfidence = $this->amounts[$amount]['ambiguous'] ? 0.8 : 1.0;
        }
        $this->fromPattern = true;
    }
}
