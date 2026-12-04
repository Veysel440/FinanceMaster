<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $opening_balance
 * @property Money|null $balance Hesaplanmış bakiye (AccountRepository doldurur), saklanmaz.
 */
class Account extends Model
{
    use HasFactory;

    public const TYPES = ['cash', 'bank', 'credit_card', 'savings'];

    /** Varsayılan hesap adı; kullanıcının hiç hesabı yokken otomatik açılır. */
    public const DEFAULT_NAME = 'Ana hesap';

    /** Hesaplanmış bakiye; veritabanına yazılmaz. */
    public ?Money $balance = null;

    protected $fillable = [
        'user_id', 'name', 'type', 'currency', 'opening_balance', 'archived_at',
    ];

    protected $casts = [
        'opening_balance' => AsMoney::class.':opening_balance_minor',
        'archived_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    public function hasMovements(): bool
    {
        return $this->transactions()->exists()
            || RecurringRule::where('account_id', $this->id)->exists()
            || Transfer::where('from_account_id', $this->id)->orWhere('to_account_id', $this->id)->exists();
    }

    /** @param Builder<Account> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }
}
