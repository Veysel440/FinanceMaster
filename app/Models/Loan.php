<?php

namespace App\Models;

use App\Domain\Debt\LoanSchedule;
use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Banka kredisi (ADR 0043). Geçerli ödeme planı saklanır; oran, kalan borç ve
 * faiz payı LoanSchedule ile hesaplanır. Ara ödeme planı değiştirir.
 *
 * @property int $principal_minor Kullanılan tutar.
 * @property CarbonImmutable $opened_on
 * @property CarbonImmutable|null $counted_from
 * @property int $plan_principal_minor
 * @property int $installment_minor
 * @property int $last_installment_minor
 * @property int $installment_count
 * @property int $paid_count
 * @property int $paid_earlier
 * @property CarbonImmutable $first_due_on
 * @property CarbonImmutable|null $next_due_on Sıradaki taksit; bitmiş kredide boş.
 * @property CarbonImmutable|null $closed_on
 * @property int|null $transfer_id Kredi parası hesaba girdiyse.
 */
class Loan extends Model
{
    public const MAX_PER_USER = 30;

    /** Ara ödemeyle değişen alanlar. */
    public const PLAN_FIELDS = [
        'plan_principal_minor', 'installment_minor', 'last_installment_minor', 'installment_count',
        'paid_count', 'paid_earlier', 'closed_on',
    ];

    protected $fillable = [
        'user_id', 'account_id', 'category_id', 'name', 'currency', 'principal_minor', 'opened_on', 'counted_from',
        'plan_principal_minor', 'installment_minor', 'last_installment_minor', 'installment_count',
        'paid_count', 'paid_earlier', 'first_due_on', 'closed_on', 'transfer_id',
    ];

    protected $casts = [
        'principal_minor' => 'integer', 'plan_principal_minor' => 'integer', 'installment_minor' => 'integer',
        'last_installment_minor' => 'integer', 'installment_count' => 'integer', 'paid_count' => 'integer', 'paid_earlier' => 'integer',
        'opened_on' => 'immutable_date', 'counted_from' => 'immutable_date', 'first_due_on' => 'immutable_date',
        'next_due_on' => 'immutable_date', 'closed_on' => 'immutable_date', 'transfer_id' => 'integer',
    ];

    private ?LoanSchedule $schedule = null;

    /** @var list<int|null>|null */
    private ?array $scheduleKey = null;

    protected static function booted(): void
    {
        static::saving(function (Loan $loan) {
            $loan->schedule = null;
            $loan->next_due_on = $loan->isOpen() && $loan->paid_count < $loan->installment_count ? $loan->dueOn($loan->paid_count + 1) : null;
        });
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

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /** @return HasMany<LoanPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(LoanPayment::class)->orderBy('id');
    }

    public function schedule(): LoanSchedule
    {
        // Plan alanları değişince (ara ödeme, refresh) eski plan kullanılmaz.
        $key = [$this->plan_principal_minor, $this->installment_minor, $this->installment_count, $this->last_installment_minor];
        if ($this->scheduleKey !== $key) {
            [$this->schedule, $this->scheduleKey] = [new LoanSchedule(...$key), $key];
        }

        return $this->schedule;
    }

    public function isOpen(): bool
    {
        return $this->closed_on === null;
    }

    /** Kalan anapara. */
    public function remaining(): int
    {
        return $this->isOpen() ? $this->schedule()->balance($this->paid_count) : 0;
    }

    /** Geçerli plandaki $n. taksitin günü. Hep ilk taksitten sayılır: 31'i, kısa aydan sonra kaymaz. */
    public function dueOn(int $n): CarbonImmutable
    {
        return $this->first_due_on->addMonthsNoOverflow($this->paid_earlier + $n - 1);
    }

    /** Son taksitin günü. */
    public function endsOn(): CarbonImmutable
    {
        return $this->closed_on ?? $this->dueOn($this->installment_count);
    }

    /** Bütün kredideki taksit sayısı (ara ödemeden önce ödenenler dahil). */
    public function totalCount(): int
    {
        return $this->paid_earlier + $this->installment_count;
    }

    /** "Konut kredisi (13/120)". */
    public function label(int $number): string
    {
        return $this->name.' ('.$number.'/'.$this->totalCount().')';
    }

    /**
     * Henüz yazılmamış taksitler.
     *
     * @return list<array{number: int, date: CarbonImmutable, amount_minor: int}>
     */
    public function pending(?CarbonImmutable $until = null): array
    {
        $items = [];
        if ($this->isOpen()) {
            for ($n = $this->paid_count + 1; $n <= $this->installment_count; $n++) {
                $date = $this->dueOn($n);
                if ($until !== null && $date->greaterThan($until)) {
                    break;
                }
                // Tutar plandan doğrudan okunur: faiz oranı çözülmez.
                $items[] = ['number' => $this->paid_earlier + $n, 'date' => $date, 'amount_minor' => $n === $this->installment_count ? $this->last_installment_minor : $this->installment_minor];
            }
        }

        return $items;
    }

    /** @param  Builder<Loan>  $query */
    public function scopeDue(Builder $query, CarbonImmutable $today): void
    {
        $query->whereNotNull('next_due_on')->where('next_due_on', '<=', $today->toDateString());
    }

    /** @return Collection<int, Loan> Kapanmamış krediler; ortak okumada bir kez okunur. */
    public static function openOf(int $userId): Collection
    {
        return SharedReads::get('loans:'.$userId, fn () => self::where('user_id', $userId)->whereNull('closed_on')->orderBy('id')->get());
    }
}
