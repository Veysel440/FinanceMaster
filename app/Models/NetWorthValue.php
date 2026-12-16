<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonImmutable $valued_on
 * @property int $amount_minor Her zaman artı; borcun işaretini türü belirler.
 */
class NetWorthValue extends Model
{
    protected $fillable = ['net_worth_item_id', 'valued_on', 'amount_minor'];

    protected $casts = ['valued_on' => 'immutable_date', 'amount_minor' => 'integer'];
}
