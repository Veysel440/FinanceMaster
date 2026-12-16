<?php

namespace App\Models;

use App\Services\Planning\Scenarios\ChangeKind;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Senaryodaki tek değişiklik. Para birimi senaryonunkidir.
 *
 * @property ChangeKind $kind
 * @property int|null $recurring_rule_id Kural silindiyse null; değişiklik etkisizdir.
 * @property int|null $amount_minor
 * @property int|null $percent Artış artı, azalış eksi.
 * @property CarbonImmutable $starts_on
 * @property int|null $months Kaç ay sürer; null ise dönem boyunca.
 */
class ScenarioChange extends Model
{
    protected $fillable = ['recurring_rule_id', 'kind', 'label', 'amount_minor', 'percent', 'starts_on', 'months'];

    protected $casts = [
        'kind' => ChangeKind::class,
        'recurring_rule_id' => 'integer',
        'amount_minor' => 'integer',
        'percent' => 'integer',
        'starts_on' => 'immutable_date',
        'months' => 'integer',
    ];

    /** @return BelongsTo<Scenario, $this> */
    public function scenario(): BelongsTo
    {
        return $this->belongsTo(Scenario::class);
    }

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }
}
