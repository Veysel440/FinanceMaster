<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bölünme günü: birleştirme (sermaye azaltımı) ve bedelsiz (ADR 0078). Adet ve para
 * tutmaz; adet, o gün eldekinden ve orandan hesaplanır.
 *
 * @property CarbonImmutable $split_on
 * @property int|null $merge_ratio Kalan pay, on milyonda bir.
 * @property int|null $bonus_ratio Lot başına yeni lot, on milyonda bir.
 */
class StockEvent extends Model
{
    public const MAX_PER_USER = 500;

    protected $fillable = ['user_id', 'stock_id', 'split_on', 'merge_ratio', 'bonus_ratio'];

    protected $casts = ['stock_id' => 'integer', 'split_on' => 'immutable_date', 'merge_ratio' => 'integer', 'bonus_ratio' => 'integer'];

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
