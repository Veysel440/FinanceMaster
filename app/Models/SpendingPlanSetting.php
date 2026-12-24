<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Harcama planı tercihi; para birimi başına bir satır (ADR 0059).
 *
 * @property CarbonImmutable|null $payday Elle girilen sonraki gelir günü.
 */
class SpendingPlanSetting extends Model
{
    /** Gelir gününün kaynağı: kendiliğinden, elle tarih, seçilen düzenli gelir, sabit süre. */
    public const SOURCES = ['auto', 'date', 'rule', 'period'];

    /** Plan en çok bu kadar gün sürer. */
    public const MAX_DAYS = 92;

    protected $fillable = ['user_id', 'currency', 'source', 'payday', 'recurring_rule_id', 'period_days', 'reserve_minor', 'savings_minor'];

    protected $attributes = ['source' => 'auto'];

    protected $casts = [
        'payday' => 'immutable_date',
        'recurring_rule_id' => 'integer',
        'period_days' => 'integer',
        'reserve_minor' => 'integer',
        'savings_minor' => 'integer',
    ];
}
