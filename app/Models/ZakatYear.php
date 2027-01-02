<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Kesinleşen bir yılın zekâtı (ADR 0102); tutarlar o günkü hesaptır, sonradan değişmez.
 *
 * @property int $user_id
 * @property CarbonImmutable $due_on
 * @property CarbonImmutable $recorded_on Hesabın yapıldığı gün.
 * @property int $nisab_minor
 * @property int $assets_minor
 * @property int $debts_minor
 * @property int $amount_minor
 */
class ZakatYear extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'due_on', 'recorded_on', 'nisab_minor', 'assets_minor', 'debts_minor', 'amount_minor'];

    protected $casts = ['due_on' => 'immutable_date:Y-m-d', 'recorded_on' => 'immutable_date:Y-m-d', 'nisab_minor' => 'integer', 'assets_minor' => 'integer', 'debts_minor' => 'integer', 'amount_minor' => 'integer'];
}
