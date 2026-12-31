<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Garantisi ve iade süresi izlenen ürün (ADR 0086). Son günler o gün dâhildir.
 *
 * @property int $user_id
 * @property int|null $transaction_id Ürünün alındığı işlem.
 * @property string $name
 * @property string|null $seller
 * @property bool $online İnternetten, telefonla ya da kapıda alındı: yasal vazgeçme hakkı vardır.
 * @property CarbonImmutable $delivered_on
 * @property int|null $return_days Satıcının iade süresi; 0 iadesi yok, boş bilinmiyor.
 * @property int $warranty_months 0 garantisi yok.
 * @property int $repair_days Tamirde geçen toplam gün; garantiye eklenir.
 * @property CarbonImmutable|null $closed_on Artık izlenmiyor (iade edildi, satıldı).
 */
class Warranty extends Model
{
    /** Mesafeli Sözleşmeler Yönetmeliği m. 9: gerekçesiz vazgeçme süresi. */
    public const ONLINE_RETURN_DAYS = 14;

    /** 6502 sayılı Kanun m. 56: garanti en az bu kadar. */
    public const LEGAL_MONTHS = 24;

    /** 6502 sayılı Kanun m. 10: bu sürede çıkan kusurda ispat satıcıdadır. */
    public const SELLER_PROVES_MONTHS = 6;

    /** Kullanıcı başına en fazla kayıt. */
    public const MAX_PER_USER = 500;

    protected $fillable = ['user_id', 'transaction_id', 'name', 'seller', 'online', 'delivered_on', 'return_days', 'warranty_months', 'repair_days', 'closed_on'];

    protected $attributes = ['repair_days' => 0];

    protected $casts = [
        'online' => 'boolean',
        'delivered_on' => 'immutable_date:Y-m-d',
        'return_days' => 'integer',
        'warranty_months' => 'integer',
        'repair_days' => 'integer',
        'closed_on' => 'immutable_date:Y-m-d',
    ];

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * İzlenenler son günü en yakın olandan, izlenmeyenler son bırakılandan başlar.
     *
     * @return array{open: Collection<int, self>, closed: Collection<int, self>}
     */
    public static function listOf(int $userId, CarbonImmutable $today): array
    {
        [$open, $closed] = self::with('transaction')->where('user_id', $userId)->orderByDesc('delivered_on')->orderByDesc('id')->get()
            ->partition(fn (self $w) => $w->closed_on === null);

        return [
            'open' => $open->sortBy(fn (self $w) => $w->nextDeadline($today)?->toDateString() ?? '9999')->values(),
            'closed' => $closed->sortByDesc('closed_on')->values(),
        ];
    }

    /** İadenin son günü. İnternetten alışta satıcı yasal süreden kısasını yazamaz; iadesi yoksa ya da bilinmiyorsa null. */
    public function returnUntil(): ?CarbonImmutable
    {
        $days = $this->return_days;
        if ($this->online && $days !== 0) {
            $days = max(self::ONLINE_RETURN_DAYS, (int) $days);
        }

        return $days ? $this->delivered_on->addDays($days) : null;
    }

    public function warrantyUntil(): ?CarbonImmutable
    {
        return $this->warranty_months === 0 ? null : $this->delivered_on->addMonthsNoOverflow($this->warranty_months)->addDays($this->repair_days);
    }

    public function sellerProvesUntil(): CarbonImmutable
    {
        return $this->delivered_on->addMonthsNoOverflow(self::SELLER_PROVES_MONTHS);
    }

    /** Henüz geçmemiş ilk son gün; ikisi de geçtiyse null. */
    public function nextDeadline(CarbonImmutable $today): ?CarbonImmutable
    {
        return collect([$this->returnUntil(), $this->warrantyUntil()])->filter(fn (?CarbonImmutable $day) => $day?->gte($today->startOfDay()))->min();
    }
}
