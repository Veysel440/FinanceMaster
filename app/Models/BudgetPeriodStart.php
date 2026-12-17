<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Elle kaydırılmış bir dönem başlangıcı (ADR 0039): maaş o ay başka gün yattı.
 *
 * @property int $user_id
 * @property Carbon $month Dönemin adı olan ayın ilk günü.
 * @property Carbon $starts_on
 */
class BudgetPeriodStart extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'month', 'starts_on'];

    protected $casts = [
        'month' => 'date:Y-m-d',
        'starts_on' => 'date:Y-m-d',
    ];
}
