<?php

namespace App\Models;

use App\Domain\Stocks\PriceLevels;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kullanıcının hisseye yazdığı seviyeler (ADR 0080); fiyatlar TL'nin on binde biridir.
 *
 * @property CarbonImmutable $set_on Yazıldığı gün; sonraki bölünmeler seviyeyi de böler.
 * @property int|null $target
 * @property int|null $resistance
 * @property int|null $support
 * @property int|null $stop_loss
 */
class StockLevel extends Model
{
    protected $fillable = ['user_id', 'stock_id', 'set_on', ...PriceLevels::NAMES];

    protected $casts = ['stock_id' => 'integer', 'set_on' => 'immutable_date', 'target' => 'integer', 'resistance' => 'integer', 'support' => 'integer', 'stop_loss' => 'integer'];

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }
}
