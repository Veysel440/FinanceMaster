<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Budget\Carry;
use App\Domain\Money\Money;
use App\Support\BusinessDate;
use App\Support\SharedReads;
use Illuminate\Database\Eloquent\Collection;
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

    /**
     * Süren dönemin gidişi (kuruş); `status` ile birlikte doldurulur, başka dönemde null.
     *
     * @var array{projected: int, daily_left: int, upcoming: int, fast: bool}|null
     */
    public ?array $pace = null;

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

    /** "Y-m". Kayıtlı metinden okunur: yüzlerce bütçede tarih nesnesi kurmak sayfayı yavaşlatıyordu. */
    public function period(): string
    {
        return substr((string) $this->getRawOriginal('month'), 0, 7);
    }

    /** recentOf'un ilk ayı: açık dönem ve sağlık puanının baktığı kapanmış dönemler, maaş gününe göre kaymış olsa da içindedir. */
    public static function recentFrom(): string
    {
        return BusinessDate::today()->startOfMonth()->subMonths(1 + (int) config('financial_health.budget_periods'))->format('Y-m');
    }

    /** @return Collection<int, Budget> Son dönemlerin ve sonrasının bütçeleri; ortak okumada bir kez okunur. */
    public static function recentOf(int $userId): Collection
    {
        return SharedReads::get('budgets:'.$userId, fn () => self::where('user_id', $userId)->where('month', '>=', self::recentFrom().'-01')->orderBy('id')->get());
    }
}
