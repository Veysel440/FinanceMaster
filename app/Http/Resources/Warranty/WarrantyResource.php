<?php

namespace App\Http\Resources\Warranty;

use App\Models\Warranty;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Garantisi ve iade süresi izlenen ürün (ADR 0086). Son günler o gün dâhildir.
 *
 * @mixin Warranty
 */
class WarrantyResource extends JsonResource
{
    public function toArray($request)
    {
        $today = BusinessDate::today()->startOfDay();
        $left = fn (?CarbonImmutable $day): ?int => $day === null ? null : (int) $today->diffInDays($day);

        return [
            'id' => (int) $this->id,
            'name' => (string) $this->name,
            'seller' => $this->seller,
            /** İnternetten, telefonla ya da kapıda alındı: 14 günlük yasal vazgeçme hakkı vardır. */
            'online' => (bool) $this->online,
            'delivered_on' => $this->delivered_on->toDateString(),
            /** Satıcının iade süresi; 0 iadesi yok, null bilinmiyor. */
            'return_days' => $this->return_days,
            /** 0 garantisi yok. */
            'warranty_months' => (int) $this->warranty_months,
            /** Tamirde geçen gün; garantiye eklenir. */
            'repair_days' => (int) $this->repair_days,
            /** Ürünün alındığı harcama. */
            'transaction_id' => $this->transaction_id,
            /** Artık izlenmiyorsa bırakıldığı gün. */
            'closed_on' => $this->closed_on?->toDateString(),
            /** İadenin son günü; iadesi yoksa ya da bilinmiyorsa null. */
            'return_until' => $this->returnUntil()?->toDateString(),
            /** Son güne kalan gün: 0 bugün, eksi geçti. */
            'return_left' => $left($this->returnUntil()),
            'warranty_until' => $this->warrantyUntil()?->toDateString(),
            'warranty_left' => $left($this->warrantyUntil()),
            /** Bu güne kadar çıkan kusurda ispat satıcıdadır; geçtiyse null. */
            'seller_proves_until' => $this->sellerProvesUntil()->gte($today) ? $this->sellerProvesUntil()->toDateString() : null,
        ];
    }
}
