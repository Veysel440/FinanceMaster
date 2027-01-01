<?php

namespace App\Models;

use App\Support\SharedReads;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bir kişiyle borç ilişkisi (ADR 0043): verilen (alacak) ya da alınan (borç) para.
 *
 * @property 'lent'|'borrowed' $direction
 * @property int $amount_minor
 * @property CarbonImmutable $opened_on
 * @property CarbonImmutable|null $due_on
 * @property int|null $transfer_id Para bir hesaptan çıktıysa ya da hesaba girdiyse.
 * @property-read Collection<int, PersonalDebtPayment> $payments
 */
class PersonalDebt extends Model
{
    public const LENT = 'lent';

    public const BORROWED = 'borrowed';

    public const DIRECTIONS = [self::LENT, self::BORROWED];

    public const MAX_PER_USER = 300;

    public const MAX_PAYMENTS = 100;

    protected $fillable = ['user_id', 'person', 'direction', 'amount_minor', 'currency', 'opened_on', 'due_on', 'note', 'transfer_id'];

    protected $casts = ['amount_minor' => 'integer', 'opened_on' => 'immutable_date', 'due_on' => 'immutable_date', 'transfer_id' => 'integer'];

    /** @return HasMany<PersonalDebtPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(PersonalDebtPayment::class)->orderBy('paid_on')->orderBy('id');
    }

    /** @return BelongsTo<Transfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(Transfer::class);
    }

    /**
     * Günü $until'e kadar gelen, bitmemiş borç ya da alacaklar.
     *
     * @param  self::LENT|self::BORROWED  $direction
     * @return list<array{id: int, person: string, due_on: CarbonImmutable, currency: string, remaining: int}>
     */
    public static function unpaid(int $userId, CarbonImmutable $until, string $direction): array
    {
        $result = [];
        $debts = self::datedOf($userId, $direction)->filter(fn (self $d) => $d->dueDay() <= $until->toDateString());
        foreach ($debts as $debt) {
            $remaining = $debt->remaining();
            if ($remaining > 0 && $debt->due_on !== null) {
                $result[] = ['id' => $debt->id, 'person' => $debt->person, 'due_on' => $debt->due_on, 'currency' => (string) $debt->currency, 'remaining' => $remaining];
            }
        }

        return $result;
    }

    /** Son gün, "Y-m-d"; kayıtlı metinden okunur. */
    public function dueDay(): string
    {
        return substr((string) $this->getRawOriginal('due_on'), 0, 10);
    }

    /** @return Collection<int, PersonalDebt> Günü belli borçlar ya da alacaklar, ödemelerinin toplamı (paid_minor) ve son günüyle (last_paid_on) tek sorguda; ortak okumada bir kez okunur. */
    public static function datedOf(int $userId, string $direction): Collection
    {
        return SharedReads::get('debts:'.$direction.':'.$userId, fn () => self::withSum('payments as paid_minor', 'amount_minor')->withMax('payments as last_paid_on', 'paid_on')
            ->where('user_id', $userId)->where('direction', $direction)
            ->whereNotNull('due_on')->orderBy('due_on')->orderBy('id')->get());
    }

    public function isLent(): bool
    {
        return $this->direction === self::LENT;
    }

    /** Ödemeler yüklenmiş ya da toplamları datedOf() ile gelmiş olmalıdır. */
    public function remaining(): int
    {
        return $this->amount_minor - (int) (array_key_exists('paid_minor', $this->attributes) ? $this->attributes['paid_minor'] : $this->payments->sum('amount_minor'));
    }
}
