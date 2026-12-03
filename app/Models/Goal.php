<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property Money $target_amount
 * @property Money $current_amount
 * @property string $currency ISO 4217 kodu.
 */
class Goal extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id', 'title', 'target_amount', 'current_amount', 'end_date',
    ];

    protected $casts = [
        'end_date' => 'date',
        'target_amount' => AsMoney::class.':target_amount_minor',
        'current_amount' => AsMoney::class.':current_amount_minor',
    ];

    protected static function booted(): void
    {
        static::creating(function (Goal $goal) {
            $goal->currency ??= User::whereKey($goal->user_id)->value('currency');
        });
    }

    /** Hedefe ulaşma yüzdesi, iki basamak ("65.42"). */
    public function progress(): string
    {
        return $this->current_amount->percentOf($this->target_amount);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
