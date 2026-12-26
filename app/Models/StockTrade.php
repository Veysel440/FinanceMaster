<?php

namespace App\Models;

use App\Domain\Stocks\StockEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Hisse alışı, satışı, takibe başlarken elde olan ya da bedelli hakkının kullanımı ve satışı (ADR 0078).
 *
 * @property 'opening'|'buy'|'sell'|'rights_buy'|'rights_sell' $side
 * @property CarbonImmutable $traded_on
 * @property int $quantity Lotun on binde biri.
 * @property int|null $price TL'nin on binde biri; açılışta boştur. Hak kullanımında kullanım fiyatı, hak satışında hakkın fiyatıdır.
 * @property int|null $cost_minor Yalnızca açılışta: toplam maliyet, kuruş.
 * @property int $fee_minor Komisyon ve BSMV, kuruş.
 * @property int|null $transfer_id Hesaba bağlıysa bakiyeyi değiştiren transfer.
 */
class StockTrade extends Model
{
    public const MAX_PER_USER = 2000;

    public const OPENING = 'opening';

    public const RIGHTS_BUY = 'rights_buy';

    public const RIGHTS_SELL = 'rights_sell';

    public const SIDES = [self::OPENING, 'buy', 'sell', self::RIGHTS_BUY, self::RIGHTS_SELL];

    /** Türün defterdeki karşılığı. */
    public const KINDS = [
        self::OPENING => StockEntry::OPENING, 'buy' => StockEntry::BUY, 'sell' => StockEntry::SELL,
        self::RIGHTS_BUY => StockEntry::RIGHTS_BUY, self::RIGHTS_SELL => StockEntry::RIGHTS_SELL,
    ];

    protected $fillable = ['user_id', 'stock_id', 'side', 'traded_on', 'quantity', 'price', 'cost_minor', 'fee_minor', 'note', 'transfer_id'];

    protected $casts = [
        'stock_id' => 'integer', 'traded_on' => 'immutable_date', 'quantity' => 'integer', 'price' => 'integer',
        'cost_minor' => 'integer', 'fee_minor' => 'integer', 'transfer_id' => 'integer',
    ];

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /** @return BelongsTo<Stock, $this> */
    public function stock(): BelongsTo
    {
        return $this->belongsTo(Stock::class);
    }

    /** Paranın çıktığı ya da girdiği hesap. */
    public function accountId(): ?int
    {
        return $this->transfer === null ? null : ($this->transfer->from_account_id ?? $this->transfer->to_account_id);
    }

    /** Hissenin değil, bedelli hakkının kaydı mı? */
    public static function isRights(string $side): bool
    {
        return $side === self::RIGHTS_BUY || $side === self::RIGHTS_SELL;
    }

    public function toEntry(): StockEntry
    {
        return new StockEntry(
            self::KINDS[$this->side], $this->traded_on->toDateString(), (int) $this->id,
            $this->quantity, (int) $this->price, $this->cost_minor ?? $this->fee_minor,
        );
    }

    /** Hesaba etkisi, kuruş: alışta masrafla birlikte eksi, satışta masraf düşülmüş artı; açılışta sıfır. */
    public function cash(): int
    {
        return $this->toEntry()->cash();
    }
}
