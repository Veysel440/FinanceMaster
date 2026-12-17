<?php

namespace App\Models;

use App\Domain\Market\MarketSymbol;
use App\Domain\Portfolio\Trade;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Altın, gümüş ya da döviz alışı veya satışı (ADR 0040).
 *
 * @property MarketSymbol $symbol
 * @property 'buy'|'sell' $side
 * @property CarbonImmutable $traded_on
 * @property int $quantity Birimin on binde biri.
 * @property int $price TL'nin on binde biri.
 * @property int $fee_minor İşçilik ya da komisyon, kuruş.
 * @property int|null $transfer_id Hesaba bağlıysa bakiyeyi değiştiren transfer.
 */
class PortfolioTrade extends Model
{
    public const MAX_PER_USER = 2000;

    public const SIDES = ['buy', 'sell'];

    protected $fillable = ['user_id', 'symbol', 'side', 'traded_on', 'quantity', 'price', 'fee_minor', 'note', 'transfer_id'];

    protected $casts = [
        'symbol' => MarketSymbol::class, 'traded_on' => 'immutable_date',
        'quantity' => 'integer', 'price' => 'integer', 'fee_minor' => 'integer', 'transfer_id' => 'integer',
    ];

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /** Paranın çıktığı ya da girdiği hesap. */
    public function accountId(): ?int
    {
        return $this->transfer === null ? null : ($this->transfer->from_account_id ?? $this->transfer->to_account_id);
    }

    public function toTrade(): Trade
    {
        return new Trade((int) $this->id, $this->side === 'sell', $this->traded_on->toDateString(), $this->quantity, $this->price, $this->fee_minor);
    }
}
