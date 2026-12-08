<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Tekrarlayan gelir/gider. Para birimi hesabınkidir. Takvim alanları
 * (sıklık, aralık, başlangıç) oluşturulduktan sonra değişmez; farklı bir
 * takvim için kural silinip yenisi açılır. Böylece üretilmiş tekrarlarla
 * çakışan bir geçmiş hiç oluşmaz.
 *
 * @property Money $amount
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property CarbonImmutable|null $next_run_on
 */
class RecurringRule extends Model
{
    use HasFactory;

    /** Kullanıcı başına en fazla kural (takvim, tahmin ve zamanlayıcı her seferinde gezer). */
    public const MAX_PER_USER = 300;

    public const FREQUENCIES = ['weekly', 'monthly', 'yearly'];

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'type', 'amount', 'description',
        'frequency', 'interval', 'start_date', 'end_date', 'paused_at',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'start_date' => 'immutable_date',
        'end_date' => 'immutable_date',
        'next_run_on' => 'immutable_date',
        'paused_at' => 'datetime',
        'interval' => 'integer',
        'occurrence_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (RecurringRule $rule) {
            // Para birimi her zaman hesabınki.
            $rule->currency = (string) Account::whereKey($rule->account_id)->value('currency');
            $rule->next_run_on = $rule->occurrence($rule->occurrence_count ?? 0);
        });
    }

    /**
     * n'inci tekrarın tarihi (0 = başlangıç). Bitiş tarihini geçerse null.
     * Ay ve yıl eklemesi taşmasızdır: 31 Ocak + 1 ay = 28/29 Şubat.
     */
    public function occurrence(int $n): ?CarbonImmutable
    {
        $start = CarbonImmutable::parse($this->start_date)->startOfDay();
        $steps = $n * max(1, (int) $this->interval);

        $date = match ($this->frequency) {
            'weekly' => $start->addWeeks($steps),
            'monthly' => $start->addMonthsNoOverflow($steps),
            'yearly' => $start->addYearsNoOverflow($steps),
        };

        if ($this->end_date !== null && $date->greaterThan(CarbonImmutable::parse($this->end_date))) {
            return null;
        }

        return $date;
    }

    /**
     * Henüz yazılmamış tekrarların `$to` dahil o güne kadarki tarihleri.
     * Vadesi geçmiş ama zamanlayıcının henüz yazmadığı tekrarlar da döner.
     *
     * @return list<CarbonImmutable>
     */
    public function pendingOccurrencesUntil(CarbonImmutable $to, int $limit = 400): array
    {
        $dates = [];
        for ($n = (int) $this->occurrence_count; count($dates) < $limit; $n++) {
            $date = $this->occurrence($n);
            if ($date === null || $date->greaterThan($to)) {
                break;
            }
            $dates[] = $date;
        }

        return $dates;
    }

    public function isPaused(): bool
    {
        return $this->paused_at !== null;
    }

    /**
     * Bugüne kadar üretilmesi gereken tekrarı olan, durdurulmamış kurallar.
     *
     * @param  Builder<RecurringRule>  $query
     */
    public function scopeDue(Builder $query, CarbonImmutable $today): void
    {
        $query->whereNull('paused_at')
            ->whereNotNull('next_run_on')
            ->whereDate('next_run_on', '<=', $today->toDateString());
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
}
