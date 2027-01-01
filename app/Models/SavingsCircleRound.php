<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Günün bir dönemi (ADR 0093).
 *
 * @property int $savings_circle_id
 * @property int $number
 * @property CarbonImmutable $due_on
 * @property bool $mine Toplananı kullanıcı alıyor.
 * @property string|null $person Toplananı alan kişi; kullanıcı isterse yazar.
 * @property CarbonImmutable|null $done_on Verildi ya da alındı.
 * @property int|null $quantity İşaretlendiğinde verilen ya da alınan miktar; gün sonradan değişse de aynı kalır.
 * @property int|null $transfer_id Hesaba yazıldıysa bakiyeyi değiştiren transfer (ADR 0094).
 * @property int|null $portfolio_trade_id Portföyden çıktıysa ya da portföye girdiyse o kayıt.
 * @property-read Transfer|null $transfer
 * @property-read PortfolioTrade|null $trade
 */
class SavingsCircleRound extends Model
{
    protected $fillable = ['savings_circle_id', 'number', 'due_on', 'mine', 'person', 'done_on', 'quantity', 'transfer_id', 'portfolio_trade_id'];

    protected $casts = [
        'number' => 'integer', 'mine' => 'boolean', 'quantity' => 'integer',
        'transfer_id' => 'integer', 'portfolio_trade_id' => 'integer',
        'due_on' => 'immutable_date:Y-m-d', 'done_on' => 'immutable_date:Y-m-d',
    ];

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /** @return BelongsTo<PortfolioTrade, $this> */
    public function trade(): BelongsTo
    {
        return $this->belongsTo(PortfolioTrade::class, 'portfolio_trade_id');
    }
}
