<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Bir ayın finansal sağlık puanı; yazıldıktan sonra değişmez (ADR 0061).
 *
 * @property CarbonImmutable $month Ayın ilk günü.
 * @property int|null $score Veri yetersizse null.
 * @property array<string, int|null> $components
 */
class FinancialHealthSnapshot extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'currency', 'month', 'version', 'score', 'coverage', 'components'];

    protected $casts = [
        'month' => 'immutable_date:Y-m-d',
        'version' => 'integer',
        'score' => 'integer',
        'coverage' => 'integer',
        'components' => 'array',
    ];
}
