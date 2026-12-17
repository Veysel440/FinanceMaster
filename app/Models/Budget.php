<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Budget\Carry;
use App\Domain\Money\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bir kategorinin aylık harcama limiti, kullanıcının para biriminde.
 *
 * @property Money $amount
 * @property string $currency ISO 4217 kodu.
 */
class Budget extends Model
{
    use HasFactory;

    /**
     * Bu ayın harcama durumu (BudgetService::statusFor). Veritabanına yazılmaz;
     * yanıt üretmeden önce denetleyici doldurur.
     *
     * @var array{status: string, spent: string, remaining: string, percent: string, message: string}|null
     */
    public ?array $status = null;

    /**
     * Harcamanın sayıldığı ilk ve son gün; `status` ile birlikte doldurulur.
     *
     * @var array{start: string, end: string}|null
     */
    public ?array $period = null;

    /** Önceki dönemlerden devreden tutar (ADR 0041); `status` ile birlikte doldurulur, kural yoksa null. */
    public ?Carry $carry = null;

    protected $fillable = [
        'user_id', 'category_id', 'amount', 'month',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'month' => 'date:Y-m-01',
    ];

    protected static function booted(): void
    {
        static::creating(function (Budget $budget) {
            $budget->currency ??= User::whereKey($budget->user_id)->value('currency');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<BudgetAlert, $this> */
    public function alerts(): HasMany
    {
        return $this->hasMany(BudgetAlert::class);
    }
}
