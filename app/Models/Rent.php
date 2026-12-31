<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Kira sözleşmesi (ADR 0085). Gider kuralıysa kullanıcı kiracıdır, gelirse ev sahibi.
 *
 * @property int $user_id
 * @property int $recurring_rule_id
 * @property CarbonImmutable $started_on Aynı kiracıyla ilk sözleşmenin başladığı gün.
 * @property CarbonImmutable|null $raised_for Yeni tutarın onaylandığı son yenileme (ADR 0088).
 * @property int|null $raised_from_minor O yenilemeden önceki kira, kuruş.
 */
class Rent extends Model
{
    /** Kullanıcı başına en fazla kira. */
    public const MAX_PER_USER = 20;

    protected $fillable = ['user_id', 'recurring_rule_id', 'started_on', 'raised_for', 'raised_from_minor'];

    protected $casts = ['started_on' => 'immutable_date:Y-m-d', 'raised_for' => 'immutable_date:Y-m-d', 'raised_from_minor' => 'integer'];

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }

    public function isRaisedFor(CarbonImmutable $renewal): bool
    {
        return $this->raised_for?->isSameDay($renewal) ?? false;
    }

    /** Sıradaki ödeme yeni dönemdeyse: daha erken değişirse eski dönemin ödemesi yeni tutarla yazılır. */
    public function canRaiseFor(CarbonImmutable $renewal): bool
    {
        return $this->rule->currency === 'TRY' && ! $this->rule->amount_varies && $this->rule->next_run_on?->gte($renewal);
    }
}
