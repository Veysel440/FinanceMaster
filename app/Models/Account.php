<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Card\StatementCycle;
use App\Domain\Money\Money;
use App\Support\SharedReads;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property Money $opening_balance
 * @property Money|null $credit_limit Yalnızca kredi kartında.
 * @property int|null $statement_day Hesap kesim günü (1–28); yalnızca kredi kartında.
 * @property int|null $payment_due_days Son ödeme: kesimden kaç gün sonra.
 * @property string|null $card_last_four Kartın son 4 hanesi; SMS'teki kart bu alanla eşleşir (ADR 0021).
 * @property Money|null $balance Hesaplanmış bakiye (AccountService doldurur), saklanmaz.
 */
class Account extends Model
{
    use HasFactory;

    public const TYPES = ['cash', 'bank', 'credit_card', 'savings'];

    public const CREDIT_CARD = 'credit_card';

    /** Son ödeme günü verilmezse: Türkiye'de kesimden sonra 10 gün yaygındır. */
    public const DEFAULT_PAYMENT_DUE_DAYS = 10;

    /** Varsayılan hesap adı; kullanıcının hiç hesabı yokken otomatik açılır. */
    public const DEFAULT_NAME = 'Ana hesap';

    /** Hesaplanmış bakiye; veritabanına yazılmaz. */
    public ?Money $balance = null;

    /** İleri tarihli hareketlerin neti (AccountService doldurur), saklanmaz. */
    public ?Money $upcoming = null;

    protected $fillable = [
        'user_id', 'name', 'type', 'currency', 'opening_balance', 'archived_at',
        'statement_day', 'payment_due_days', 'credit_limit', 'card_last_four',
    ];

    protected $casts = [
        'opening_balance' => AsMoney::class.':opening_balance_minor',
        'credit_limit' => AsMoney::class.':credit_limit_minor',
        'statement_day' => 'integer',
        'payment_due_days' => 'integer',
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

    public function isCreditCard(): bool
    {
        return $this->type === self::CREDIT_CARD;
    }

    /** Kesim günü girilmiş kredi kartının ekstre döngüsü; yoksa null. */
    public function statementCycle(): ?StatementCycle
    {
        if (! $this->isCreditCard() || $this->statement_day === null) {
            return null;
        }

        return new StatementCycle($this->statement_day, $this->payment_due_days ?? self::DEFAULT_PAYMENT_DUE_DAYS);
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
    }

    /**
     * Hesabın geçmişi ya da süren bir yükümlülüğü var: silinmez, arşivlenir.
     * Altın, döviz ve kişi borçları hesaba transferle bağlıdır.
     */
    public function isInUse(): bool
    {
        return $this->transactions()->exists()
            || Loan::where('account_id', $this->id)->exists()
            || Reconciliation::where('account_id', $this->id)->exists()
            || RecurringRule::where('account_id', $this->id)->exists()
            || InstallmentPlan::where('account_id', $this->id)->exists()
            || Transfer::where('from_account_id', $this->id)->orWhere('to_account_id', $this->id)->exists();
    }

    /** @param Builder<Account> $query */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull('archived_at');
    }

    /** @return Collection<int, Account> Kullanıcının arşivlenmemiş hesapları; ortak okumada bir kez okunur. */
    public static function activeOf(int $userId): Collection
    {
        return SharedReads::get('accounts:'.$userId, fn () => self::where('user_id', $userId)->active()->orderBy('id')->get());
    }
}
