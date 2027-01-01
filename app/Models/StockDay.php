<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kullanıcının yazdığı borsa günü (ADR 0098). Halka arz olan şirketin kodu henüz listede olmayabilir: ad serbest metindir.
 * Lot, fiyat ve tutar tutmaz (ADR 0081).
 *
 * @property int $user_id
 * @property string $kind
 * @property string $name Şirketin adı ya da hisse kodu.
 * @property CarbonImmutable $on_date
 */
class StockDay extends Model
{
    /** Takvimde ve hatırlatmada aynı adla geçer. */
    public const IPO = 'stock_ipo';

    public const DIVIDEND = 'stock_dividend';

    public const REPORT = 'stock_report';

    public const KINDS = [self::IPO, self::DIVIDEND, self::REPORT];

    /** Kullanıcı başına en fazla kayıt. */
    public const MAX_PER_USER = 100;

    protected $fillable = ['user_id', 'kind', 'name', 'on_date'];

    protected $casts = ['on_date' => 'immutable_date'];
}
