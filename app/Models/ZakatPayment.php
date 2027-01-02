<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Verilen zekât, fitre ya da sadaka (ADR 0102). Hesap bakiyesini değiştirmez.
 *
 * @property int $user_id
 * @property string $kind
 * @property CarbonImmutable $paid_on
 * @property int $amount_minor
 * @property string|null $note
 */
class ZakatPayment extends Model
{
    public const ZAKAT = 'zakat';

    public const KINDS = [self::ZAKAT, 'fitre', 'sadaka'];

    public const MAX_PER_USER = 1000;

    protected $fillable = ['user_id', 'kind', 'paid_on', 'amount_minor', 'note'];

    protected $casts = ['paid_on' => 'immutable_date:Y-m-d', 'amount_minor' => 'integer'];
}
