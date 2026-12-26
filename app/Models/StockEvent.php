<?php

namespace App\Models;

use App\Domain\Stocks\StockEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bölünme günü: birleştirme (sermaye azaltımı), bedelsiz ve bedelli (ADR 0078). Adet ve
 * para tutmaz; adet ve hak, o gün eldekinden ve orandan hesaplanır.
 *
 * @property CarbonImmutable $split_on
 * @property int|null $merge_ratio Kalan pay, on milyonda bir.
 * @property int|null $bonus_ratio Lot başına yeni lot, on milyonda bir.
 * @property int|null $rights_ratio Bedellide lot başına hak, on milyonda bir.
 * @property int|null $rights_price Hakkın kullanım fiyatı, TL'nin on binde biri.
 * @property CarbonImmutable|null $rights_until Hakkın son günü.
 */
class StockEvent extends Model
{
    public const MAX_PER_USER = 500;

    protected $fillable = ['user_id', 'stock_id', 'split_on', 'merge_ratio', 'bonus_ratio', 'rights_ratio', 'rights_price', 'rights_until'];

    protected $casts = [
        'stock_id' => 'integer', 'split_on' => 'immutable_date', 'merge_ratio' => 'integer', 'bonus_ratio' => 'integer',
        'rights_ratio' => 'integer', 'rights_price' => 'integer', 'rights_until' => 'immutable_date',
    ];

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    public function toEntry(): StockEntry
    {
        return new StockEntry(
            StockEntry::SPLIT, $this->split_on->toDateString(), (int) $this->id, price: (int) $this->rights_price,
            merge: $this->merge_ratio, bonus: $this->bonus_ratio, rights: $this->rights_ratio, until: (string) $this->rights_until?->toDateString(),
        );
    }
}
