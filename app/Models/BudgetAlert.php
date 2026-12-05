<?php

namespace App\Models;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bütçe eşiği uyarısı ve aynı zamanda gönderim kuyruğu (outbox) satırı.
 * pending → bildirim bekliyor; sending → bir süreç gönderiyor (claimed_at);
 * sent → gönderildi; skipped → aynı anda daha yüksek bir eşik geçildiği için
 * ayrıca bildirilmedi; failed → deneme hakkı bitti, elle incelenmeli.
 */
class BudgetAlert extends Model
{
    public const UPDATED_AT = null;

    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    protected $fillable = [
        'budget_id', 'threshold', 'status', 'spent_minor', 'limit_minor', 'currency', 'attempts', 'claimed_at', 'delivered_at',
    ];

    protected $casts = [
        'claimed_at' => 'datetime',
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
