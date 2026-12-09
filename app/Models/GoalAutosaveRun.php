<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Otomatik birikimin bir ayki çalışması. (plan, ay) benzersizdir.
 *
 * @property int $id
 * @property int $goal_autosave_id
 * @property string $period
 * @property string $status
 * @property int $amount_minor
 * @property int|null $goal_contribution_id
 * @property int|null $transfer_id
 * @property CarbonImmutable $ran_on
 */
class GoalAutosaveRun extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'goal_autosave_id', 'period', 'status', 'amount_minor', 'goal_contribution_id', 'transfer_id', 'ran_on',
    ];

    protected $casts = [
        'amount_minor' => 'integer',
        'ran_on' => 'immutable_date',
    ];
}
