<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Takip edilen hisse (ADR 0097). Adet, fiyat ve tutar tutmaz (ADR 0081).
 *
 * @property int $user_id
 * @property int $stock_id
 * @property string|null $note
 * @property-read Stock $stock
 */
class StockWatch extends Model
{
    /** Kullanıcı başına en fazla hisse. */
    public const MAX_PER_USER = 100;

    protected $fillable = ['user_id', 'stock_id', 'note'];

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
