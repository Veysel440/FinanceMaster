<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Currency;
use App\Domain\Money\CurrencyMismatch;
use App\Domain\Money\Money;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Gelir ya da gider. Para birimi her zaman bağlı olduğu hesabınkidir;
 * istekten alınmaz. Hesaplar arası para hareketi Transfer'dir, işlem değil.
 *
 * @property Money $amount
 * @property string $currency ISO 4217 kodu; hesabın para birimi.
 */
class Transaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'type', 'amount', 'date', 'description',
        'recurring_rule_id', 'recurring_occurrence_on',
        'installment_plan_id', 'installment_number',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'date' => 'date',
        'recurring_occurrence_on' => 'date',
        'installment_number' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (Transaction $transaction) {
            if ($transaction->getAttribute('account_id') === null) {
                $transaction->account_id = app(AccountService::class)->defaultFor($transaction->user_id)->id;
            }

            $accountCurrency = Currency::from((string) Account::whereKey($transaction->account_id)->value('currency'));

            // Money nesnesiyle başka birimde tutar verildiyse sessizce yeniden etiketlenmez.
            $given = $transaction->getAttribute('currency'); // Yeni kayıtta henüz boş olabilir.
            if ($transaction->isDirty('currency') && $given !== null && $given !== $accountCurrency->value) {
                throw CurrencyMismatch::between(Currency::from($given), $accountCurrency);
            }

            $minor = $transaction->getAttributes()['amount_minor'] ?? null;
            if ($minor !== null) {
                $transaction->amount = Money::ofMinor((int) $minor, $accountCurrency);
            } else {
                $transaction->currency = $accountCurrency->value;
            }
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
