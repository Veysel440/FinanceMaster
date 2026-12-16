<?php

namespace App\Services\NetWorth;

/**
 * Net varlığın bir kalemi: hesap, taksit borcu ya da elle izlenen kalem.
 * Bakiyeler ölçüm günlerine göredir; null o gün kalem yok demektir.
 */
final readonly class Position
{
    public const ACCOUNT = 'account';

    public const INSTALLMENTS = 'installments';

    public const ITEM = 'item';

    /**
     * @param  self::*  $source
     * @param  non-empty-list<int|null>  $balances  İşaretli: borç eksi.
     * @param  array<int, int>  $flows  Ölçüm sırası → bir öncekinden beri gelir − gider (yalnızca hesapta).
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
        /** Elle izlenen kalemin son değer tarihi. */
        public ?string $valuedOn = null,
    ) {}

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
