<?php

namespace App\Models;

use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Günü gelmiş, gerçek tutarı beklenen fatura tekrarı (ADR 0054). Ödenince ya da
 * atlanınca silinir; geçmişi kurala bağlı işlemlerdir.
 *
 * @property CarbonImmutable $due_on
 */
class RecurringPending extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['user_id', 'recurring_rule_id', 'due_on'];

    protected $casts = ['due_on' => 'immutable_date'];

    /** @return BelongsTo<RecurringRule, $this> */
    public function rule(): BelongsTo
    {
        return $this->belongsTo(RecurringRule::class, 'recurring_rule_id');
    }

    /**
     * Arşivlenmemiş hesaplardaki bekleyenler, en eskisi önce.
     *
     * @return Builder<RecurringPending>
     */
    public static function open(int $userId): Builder
    {
        return self::with('rule.category:id,name', 'rule.account:id,name,currency')
            ->where('user_id', $userId)
            ->whereHas('rule.account', fn ($q) => $q->whereNull('archived_at'))
            ->orderBy('due_on')->orderBy('id');
    }

    /** @return Collection<int, RecurringPending> open() sonucu; ortak okumada bir kez okunur. */
    public static function openOf(int $userId): Collection
    {
        return SharedReads::get('pendings:'.$userId, function () use ($userId) {
            $accounts = Account::activeOf($userId)->keyBy('id');
            $rules = RecurringRule::allOf($userId)->whereIn('account_id', $accounts->modelKeys())->keyBy('id');

            return self::where('user_id', $userId)->whereIn('recurring_rule_id', $rules->modelKeys())->orderBy('due_on')->orderBy('id')->get()
                ->each(fn (self $p) => $p->setRelation('rule', $rules[$p->recurring_rule_id]->setRelation('account', $accounts[$rules[$p->recurring_rule_id]->account_id])));
        });
    }
}
