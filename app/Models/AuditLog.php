<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Değiştirilemez denetim kaydı. Güncelleme ve silme reddedilir; düzeltme
 * gerekiyorsa yeni bir kayıt eklenir.
 */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /** Kayıt tutulan türler; API süzgeci bunları kabul eder (AuditLogTest yazılan her türü burada arar). */
    public const SUBJECTS = [
        'account', 'budget', 'debt_payment', 'goal', 'goal_autosave', 'goal_autosave_run', 'goal_contribution',
        'installment_plan', 'loan', 'net_worth_item', 'net_worth_value', 'personal_debt', 'portfolio_trade', 'project',
        'recurring_rule', 'stock_event', 'stock_trade', 'transaction', 'transaction_rule', 'transfer', 'user',
    ];

    protected $fillable = [
        'user_id', 'action', 'subject_type', 'subject_id', 'before', 'after', 'request_id', 'ip',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Denetim kaydı değiştirilemez.'));
        static::deleting(fn () => throw new LogicException('Denetim kaydı silinemez.'));
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
