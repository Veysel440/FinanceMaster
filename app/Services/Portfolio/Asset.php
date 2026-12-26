<?php

namespace App\Services\Portfolio;

/** Bir varlığın ölçüm günlerindeki durumu. Listeler gün sırasındadır; tutarlar TL kuruşudur. */
final readonly class Asset
{
    /**
     * @param  non-empty-list<int>  $quantities
     * @param  non-empty-list<int>  $values  O günün alış fiyatıyla.
     * @param  non-empty-list<int>  $costs
     * @param  non-empty-list<int>  $realised  İlk kayıttan o güne kadar satışlardan kâr.
     * @param  array{day: string, price: int, market: bool}  $price  Son bilinen fiyat; market: piyasa kaydı mı, kullanıcının kendi işlem fiyatı mı.
     */
    public function __construct(
        public string $symbol,
        public array $quantities,
        public array $values,
        public array $costs,
        public array $realised,
        public array $price,
        /** Değer hesaplanan her günün yakın tarihli bir fiyatı var mı? */
        public bool $exact,
        /** Hissede borsa kodu; altın ve dövizde boş. */
        public string $code = '',
        /** Hissenin kimliği; altın ve dövizde null. */
        public ?int $stockId = null,
        /** @var list<int> O güne kadarki açılışlarda takipten önce oluşan kâr; altın ve dövizde boş. */
        public array $carried = [],
        /** @var array{left: int, price: int, until: string, open: bool, value: int}|null Hissede kullanılmamış bedelli hakkı; değeri $values içindedir. */
        public ?array $rights = null,
    ) {}

    /** Eldeki kaldı mı? Bütün lotu satılan hissenin süren hakkı da eldedir. */
    public function isHeld(): bool
    {
        return $this->quantity() > 0 || $this->value() > 0;
    }

    public function quantity(): int
    {
        return $this->quantities[array_key_last($this->quantities)];
    }

    public function value(): int
    {
        return $this->values[array_key_last($this->values)];
    }

    public function cost(): int
    {
        return $this->costs[array_key_last($this->costs)];
    }

    public function gain(): int
    {
        return $this->realised[array_key_last($this->realised)];
    }
}
