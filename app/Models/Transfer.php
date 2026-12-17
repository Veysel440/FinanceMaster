<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * İki hesap arasında para hareketi. Altın ve döviz alış/satışında karşı uç
 * hesap değil portföydür ve boştur (ADR 0040).
 *
 * @property Money $amount
 * @property int|null $from_account_id
 * @property int|null $to_account_id
 */
class Transfer extends Model
{
    protected $fillable = [
        'user_id', 'from_account_id', 'to_account_id', 'amount', 'date', 'description',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'date' => 'date',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function fromAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'from_account_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function toAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'to_account_id');
    }
}
