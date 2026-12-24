<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Card\InstallmentSchedule;
use App\Domain\Money\Money;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Kredi kartıyla taksitli alışveriş (ADR 0018). Taksitler önceden borç
 * olarak yazılmaz; her biri düştüğü gün gider işlemi olarak yazılır
 * (PostDueInstallments). Tutar, taksit sayısı ve tarihler oluşturulduktan
 * sonra değişmez; yanlış girilen plan silinip yeniden açılır.
 *
 * @property Money $total
 * @property CarbonImmutable $purchase_date
 * @property CarbonImmutable|null $anchor_on
 * @property int|null $anchor_day Kartın kesim günü; boşsa anchor_on'un günü.
 * @property CarbonImmutable|null $next_charge_on
 */
class InstallmentPlan extends Model
{
    use HasFactory;

    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    /** Kullanıcı başına en fazla aktif plan. */
    public const MAX_ACTIVE_PER_USER = 300;

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'description', 'total',
        'installment_count', 'purchase_date', 'anchor_on', 'anchor_day', 'posted_count', 'status',
    ];

    protected $casts = [
        'total' => AsMoney::class.':total_minor',
        'installment_count' => 'integer',
        'posted_count' => 'integer',
        'purchase_date' => 'immutable_date',
        'anchor_on' => 'immutable_date',
        'anchor_day' => 'integer',
        'next_charge_on' => 'immutable_date',
    ];

    protected static function booted(): void
    {
        static::saving(function (InstallmentPlan $plan) {
            // Para birimi her zaman kartınki; kart değişmedikçe yeniden sorulmaz.
            if (! isset($plan->getAttributes()['currency']) || $plan->isDirty('account_id')) {
                $plan->currency = (string) Account::whereKey($plan->account_id)->value('currency');
            }

            if ($plan->status === self::ACTIVE && $plan->posted_count >= $plan->installment_count) {
                $plan->status = self::COMPLETED;
            }
            $plan->next_charge_on = $plan->status === self::ACTIVE ? $plan->schedule()->date($plan->posted_count + 1) : null;
        });
    }

    public function schedule(): InstallmentSchedule
    {
        return new InstallmentSchedule(
            $this->total,
            $this->installment_count,
            CarbonImmutable::parse($this->purchase_date),
            $this->anchor_on ? CarbonImmutable::parse($this->anchor_on) : null,
            $this->anchor_day,
        );
    }

    public function isActive(): bool
    {
        return $this->status === self::ACTIVE;
    }

    /** Henüz yazılmamış taksitlerin toplamı; kart limitinden düşer. */
    public function remaining(): Money
    {
        if (! $this->isActive()) {
            return Money::zero($this->total->currency);
        }

        return $this->schedule()->remainingFrom($this->posted_count + 1);
    }

    /**
     * Henüz yazılmamış taksitler: [taksit no, tarih, tutar].
     *
     * @return list<array{number: int, date: CarbonImmutable, amount: Money}>
     */
    public function pendingInstallments(?CarbonImmutable $until = null): array
    {
        if (! $this->isActive()) {
            return [];
        }

        $schedule = $this->schedule();
        $items = [];
        for ($n = $this->posted_count + 1; $n <= $this->installment_count; $n++) {
            $date = $schedule->date($n);
            if ($until !== null && $date->greaterThan($until)) {
                break;
            }
            $items[] = ['number' => $n, 'date' => $date, 'amount' => $schedule->amount($n)];
        }

        return $items;
    }

    /** Taksit işleminin açıklaması: "Telefon (3/12)". */
    public function installmentDescription(int $number): string
    {
        $title = $this->description ?: (string) $this->category?->name;

        return trim($title.' ('.$number.'/'.$this->installment_count.')');
    }

    /**
     * Bugüne kadar yazılması gereken taksiti olan etkin planlar.
     *
     * @param  Builder<InstallmentPlan>  $query
     */
    public function scopeDue(Builder $query, CarbonImmutable $today): void
    {
        $query->where('status', self::ACTIVE)
            ->whereNotNull('next_charge_on')
            ->whereDate('next_charge_on', '<=', $today->toDateString());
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

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return Collection<int, InstallmentPlan> Süren taksitler, kategorileriyle; ortak okumada bir kez okunur. */
    public static function activeOf(int $userId): Collection
    {
        return SharedReads::get('installments:'.$userId, fn () => Category::attachTo($userId, self::where('user_id', $userId)->where('status', self::ACTIVE)->orderBy('id')->get()));
    }
}
