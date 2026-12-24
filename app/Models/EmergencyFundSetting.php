<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Acil durum fonu tercihi; para birimi başına bir satır (ADR 0060).
 *
 * @property int|null $expense_minor Elle girilen aylık zorunlu gider; boşsa kayıtlardan hesaplanır.
 * @property int|null $monthly_minor Her ay fona eklenecek tutar; boşsa otomatik birikim planlarından.
 * @property int|null $extra_minor Uygulamada hesabı olmayan birikim.
 * @property list<string>|null $assets Fona sayılan portföy varlıkları.
 */
class EmergencyFundSetting extends Model
{
    public const DEFAULT_MONTHS = 6;

    public const MAX_MONTHS = 36;

    protected $fillable = ['user_id', 'currency', 'target_months', 'expense_minor', 'monthly_minor', 'extra_minor', 'assets', 'goal_id'];

    protected $attributes = ['target_months' => self::DEFAULT_MONTHS];

    protected $casts = [
        'target_months' => 'integer',
        'expense_minor' => 'integer',
        'monthly_minor' => 'integer',
        'extra_minor' => 'integer',
        'assets' => 'array',
        'goal_id' => 'integer',
    ];
}
