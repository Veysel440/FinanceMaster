<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Takvimdeki olay: tekrarlayan kuralın planlanan tekrarı, kredi kartı
 * ya da kredi taksiti, elden borç ya da alacağın günü, kart ekstresinin son ödeme günü, hedefin son tarihi,
 * aboneliği iptal için son gün, kiranın yenilendiği gün, iadenin ya da garantinin son günü,
 * aracın MTV, muayene, egzoz, trafik sigortası ya da kasko günü, altın ya da para gününün toplanması, vadeli hesabın vadesi.
 *
 * @property array{date: string, kind: string, title: string, type: string|null, amount_minor: int|null, currency: string, ref_id: int, planned: bool, remaining_minor?: int} $resource
 */
class CalendarEventResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;

        return [
            'date' => (string) $r['date'],
            /** @var 'recurring'|'installment'|'loan'|'debt'|'receivable'|'card_due'|'goal_deadline'|'cancel_by'|'rent_renewal'|'return_by'|'warranty_end'|'vehicle_tax'|'inspection_end'|'exhaust_end'|'insurance_end'|'casco_end'|'rent_tax_filing'|'rent_tax_second'|'zakat_due'|'stock_ipo'|'stock_dividend'|'stock_report'|'circle'|'circle_turn'|'deposit' */
            'kind' => $r['kind'],
            'title' => (string) $r['title'],
            /** @var 'income'|'expense'|null */
            'type' => $r['type'],
            /** Planlanan tutar; vadeli hesapta anapara dâhil ele geçecek; hedefte kalan tutar; kartta ekstre tutarı (kesilmemişse tahmin); iptal gününde vazgeçilmezse ödenecek tutar. Kira yenilemesi, iade, garanti, araç, kira beyanı, zekât ve altın gününde null. */
            'amount' => $r['amount_minor'] === null ? null : Money::decimal($r['amount_minor'], $r['currency']),
            /**
             * Kesilmiş kart ekstresinden ödenmeyen kısım ("0.00": ödendi); öbür olaylarda ve tahminde null.
             *
             * @var string|null
             */
            'remaining' => ! isset($r['remaining_minor']) || $r['planned'] ? null : Money::decimal($r['remaining_minor'], $r['currency']),
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $r['currency'],
            /** Kural, taksit planı, kredi, kişi borcu, kart (hesap), hedef, kira, garanti, araç, gün takibi ya da vadeli hesap kaydı kimliği; kira beyanında gelirin yılı; zekâtta günün yılı. */
            'ref_id' => (int) $r['ref_id'],
        ];
    }
}
