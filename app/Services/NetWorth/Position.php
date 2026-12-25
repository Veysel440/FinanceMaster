<?php

namespace App\Services\NetWorth;

/**
 * Net varlığın bir kalemi: hesap, taksit borcu, elle izlenen kalem ya da
 * portföydeki altın, döviz ya da hisse.
 * Bakiyeler ölçüm günlerine göredir; null o gün kalem yok demektir.
 */
final readonly class Position
{
    public const ACCOUNT = 'account';

    public const INSTALLMENTS = 'installments';

    public const ITEM = 'item';

    public const PORTFOLIO = 'portfolio';

    /** Hisse (ADR 0078); değeri kullanıcının yazdığı son fiyattandır. */
    public const STOCK = 'stock';

    /** Kredi (ADR 0043). */
    public const LOAN = 'loan';

    /** Elden borç ve alacaklar; kişi adı taşımaz, yön ve birim başına tek kalemdir. */
    public const PEOPLE = 'people';

    /**
     * @param  self::*  $source
     * @param  non-empty-list<int|null>  $balances  İşaretli: borç eksi.
     * @param  array<int, int>  $flows  Ölçüm sırası → bir öncekinden beri gelir − gider (hesapta) ya da yatırılan net para (portföyde).
     */
    public function __construct(
        public string $source,
        public string $currency,
        public array $balances,
        public array $flows = [],
        /** Sayfadaki ad ve tür. */
        public string $name = '',
        public string $type = '',
        public ?int $id = null,
        /** Elle izlenen kalemin son değer, hissenin son fiyat tarihi. */
        public ?string $valuedOn = null,
        /** @var array<int, int> Ölçüm sırası → bir öncekinden beri hesaptan ödenen anapara; net varlığı değiştirmez (ADR 0075). */
        public array $repaid = [],
        /** @var array<int, int> Ölçüm sırası → bir öncekinden beri başka birime bozdurulan ya da ondan gelen; nedeni kur farkıdır (ADR 0076). */
        public array $exchanged = [],
    ) {}

    /** Fiyatı değişen, para konunca büyüyen kalem: altın, döviz ve hisse. */
    public function isInvestment(): bool
    {
        return $this->source === self::PORTFOLIO || $this->source === self::STOCK;
    }

    /** Bugünkü değer. */
    public function current(): ?int
    {
        return $this->balances[array_key_last($this->balances)];
    }

    public function isDebt(): bool
    {
        return $this->current() < 0 || ($this->source === self::ITEM && ItemKind::from($this->type)->isDebt());
    }
}
