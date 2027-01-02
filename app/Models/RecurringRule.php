<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Domain\Money\Money;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Tekrarlayan gelir/gider. Para birimi hesabınkidir. Takvim alanları
 * (sıklık, aralık, başlangıç) oluşturulduktan sonra değişmez; farklı bir
 * takvim için kural silinip yenisi açılır. Böylece üretilmiş tekrarlarla
 * çakışan bir geçmiş hiç oluşmaz.
 *
 * @property Money $amount Tutar; `amount_varies` ise son ödemelerin ortalaması (tahmin).
 * @property bool|null $amount_varies Tutarı her dönem değişen fatura: işlem yazılmaz, tekrar bekler (ADR 0054).
 * @property CarbonImmutable $start_date
 * @property CarbonImmutable|null $end_date
 * @property CarbonImmutable|null $cancel_by Kullanıcının vazgeçebileceği son gün; yalnız hatırlatılır (ADR 0057).
 * @property CarbonImmutable|null $next_run_on
 */
class RecurringRule extends Model
{
    use HasFactory;

    /** Kullanıcı başına en fazla kural (takvim, tahmin ve zamanlayıcı her seferinde gezer). */
    public const MAX_PER_USER = 300;

    public const FREQUENCIES = ['weekly', 'monthly', 'yearly'];

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'project_id', 'type', 'amount', 'amount_varies', 'description',
        'frequency', 'interval', 'start_date', 'end_date', 'cancel_by', 'paused_at',
    ];

    protected $casts = [
        'amount' => AsMoney::class.':amount_minor',
        'start_date' => 'immutable_date',
        'end_date' => 'immutable_date',
        'cancel_by' => 'immutable_date',
        'next_run_on' => 'immutable_date',
        'paused_at' => 'datetime',
        'amount_varies' => 'boolean',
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
        return ($this->schedule())($n);
    }

    /**
     * Tekrar sırasından tarihe giden hesap. Model alanları bir kez okunur:
     * uzun dönemli tahminlerde yüzlerce tekrar art arda istenir.
     *
     * @return Closure(int): ?CarbonImmutable
     */
    private function schedule(): Closure
    {
        $start = CarbonImmutable::parse($this->start_date)->startOfDay();
        $end = $this->end_date === null ? null : CarbonImmutable::parse($this->end_date);
        $interval = max(1, (int) $this->interval);
        $frequency = $this->frequency;

        return function (int $n) use ($start, $end, $interval, $frequency): ?CarbonImmutable {
            $date = match ($frequency) {
                'weekly' => $start->addDays($n * $interval * 7),
                'monthly' => $start->addMonthsNoOverflow($n * $interval),
                'yearly' => $start->addYearsNoOverflow($n * $interval),
            };

            return $end !== null && $date->greaterThan($end) ? null : $date;
        };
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
        $occurrence = $this->schedule();
        for ($n = (int) $this->occurrence_count; count($dates) < $limit; $n++) {
            $date = $occurrence($n);
            if ($date === null || $date->greaterThan($to)) {
                break;
            }
            $dates[] = $date;
        }

        return $dates;
    }

    /** @return HasOne<SubscriptionDetail, $this> */
    public function detail(): HasOne
    {
        return $this->hasOne(SubscriptionDetail::class);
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

    /**
     * İptal günü bu aralıkta olan süren giderler. Karttan ödenenler de girer: ekstre
     * hatırlatması iptal gününü söylemez.
     *
     * @param  Builder<RecurringRule>  $query
     */
    public function scopeCancelBetween(Builder $query, int $userId, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $query->with('category:id,name')
            ->where('user_id', $userId)
            ->where('type', 'expense')
            ->whereNull('paused_at')
            ->whereNotNull('next_run_on')
            ->whereBetween('cancel_by', [$from->toDateString(), $to->toDateString()])
            ->whereHas('account', fn ($q) => $q->whereNull('archived_at'));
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

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return HasMany<Transaction, $this> */
    public function transactions(): HasMany
    {
        return $this->hasMany(Transaction::class);
    }

    /** @return Collection<int, RecurringRule> Kullanıcının bütün kuralları, kategorileriyle; ortak okumada bir kez okunur. */
    public static function allOf(int $userId): Collection
    {
        return SharedReads::get('rules:'.$userId, fn () => Category::attachTo($userId, self::where('user_id', $userId)->orderBy('id')
            // Maaş bağı (ADR 0101) aynı sorguda gelir: bağlamayan kullanıcıda ek sorgu olmaz.
            ->addSelect(['salary_link_id' => SalaryLink::select('id')->whereColumn('recurring_rule_id', 'recurring_rules.id')])->get()));
    }
}
