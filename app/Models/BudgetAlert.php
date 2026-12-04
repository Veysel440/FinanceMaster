<?php

namespace App\Models;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bütçe eşiği uyarısı ve aynı zamanda gönderim kuyruğu (outbox) satırı.
 * pending → bildirim bekliyor; sent → gönderildi; skipped → aynı anda daha
 * yüksek bir eşik geçildiği için ayrıca bildirilmedi.
 */
class BudgetAlert extends Model
{
    public const UPDATED_AT = null;

    public const PENDING = 'pending';

    public const SENT = 'sent';

    public const SKIPPED = 'skipped';

    protected $fillable = [
        'budget_id', 'threshold', 'status', 'spent_minor', 'limit_minor', 'currency', 'attempts', 'delivered_at',
    ];

    protected $casts = [
        'delivered_at' => 'datetime',
    ];

    /** @return BelongsTo<Budget, $this> */
    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function spent(): Money
    {
        return Money::ofMinor($this->spent_minor, Currency::from((string) $this->currency));
    }

    public function limit(): Money
    {
        return Money::ofMinor($this->limit_minor, Currency::from((string) $this->currency));
    }
}
