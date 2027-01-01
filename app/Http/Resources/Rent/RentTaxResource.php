<?php

namespace App\Http\Resources\Rent;

use App\Domain\Money\IntegerMath;
use App\Domain\Rent\RentTax;
use App\Http\Resources\Planning\Money;
use App\Models\RentalHomeExpense;
use App\Models\RentTaxAnswer;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bir yılın konut kirası ve vergi tahmini (ADR 0091, 0092). Tutarlar TL'dir. Beyanname değildir.
 *
 * @phpstan-import-type Report from RentTaxReport
 * @phpstan-import-type Estimate from RentTax
 *
 * @property Report $resource
 */
class RentTaxResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $year = $r['year'];
        $today = BusinessDate::today();
        $known = RentTax::knows($year);

        return [
            /** @var int */
            'year' => $year,
            /** @var list<int> Seçilebilen yıllar, yenisi önce. */
            'years' => RentTaxReport::years($today),
            /** Yıl bitmedi: kiralar bugüne kadar sayıldı. */
            'open' => $year === $today->year,
            /**
             * `empty` kira toplamı yok; `unknown` yılın vergi tutarları bilinmiyor; `ask` sorular yanıtlanmalı; `none` istisnayı
             * aşmıyor; `business`, `other` beyan edilir ama burada hesaplanmaz; `due` vergi `lump` ve `real` içindedir.
             *
             * @var 'empty'|'unknown'|'ask'|'business'|'none'|'other'|'due'
             */
            'status' => $r['status'],
            /** Kullanıcıya ait yıllık kira. */
            'gross' => $this->money($r['gross']),
            /** @var string|null Yılın konut istisnası; yılın tutarları bilinmiyorsa null. */
            'exemption' => $known ? $this->money(RentTax::exemption($year)) : null,
            /** @var string|null Brüt gelirlerin toplamı bunu aşarsa istisna yoktur. */
            'income_limit' => $known ? $this->money(RentTax::limit($year)) : null,
            /** @var bool İstisna bu kiraya uygulanıyor. */
            'exempt' => $r['exempt'],
            /** @var int Götürü giderin yüzdesi. */
            'lump_percent' => RentTax::LUMP_PERCENT,
            /** İndirilebilir giderler bunu aşarsa gerçek gider daha az vergi çıkarır. */
            'real_threshold' => $this->money(IntegerMath::mulDiv($r['gross'], RentTax::LUMP_PERCENT, 100)),
            /**
             * İstisna soruları; yanıtlanmadıysa null.
             *
             * @var array{business: bool, over_limit: bool, other_income: bool}|null
             */
            'answers' => $r['answers']?->only(RentTaxAnswer::QUESTIONS),
            /**
             * Götürü giderle tahmin. `expense` indirilen gider, `base` vergiye esas tutar, `first` ve `second` taksitler;
             * `stamp` ilk taksitle ödenen damga vergisi, tutarı açıklanmadıysa null.
             *
             * @var array{exemption: string, expense: string, base: string, tax: string, first: string, second: string, stamp: string|null}|null
             */
            'lump' => $this->estimate($r['estimate']),
            /**
             * Gerçek giderle tahmin; gider yazılmadıysa null.
             *
             * @var array{exemption: string, expense: string, base: string, tax: string, first: string, second: string, stamp: string|null}|null
             */
            'real' => $this->estimate($r['real']),
            /**
             * `mine` kullanıcının payı; `recorded` ve `count` kayıtlardan okunan toplam; `typed` elle yazılan toplam ya da null.
             * `foreign`: dövizli kira kaydı var ve toplama girmedi.
             *
             * @var list<array{id: int, name: string, source: string|null, share_part: int, share_whole: int, mine: string, recorded: string, count: int, typed: string|null, foreign: bool}>
             */
            'homes' => array_map(fn (array $item) => [
                'id' => $item['home']->id,
                'name' => $item['home']->name,
                'source' => $item['home']->source() ?: null,
                'share_part' => $item['home']->share_part,
                'share_whole' => $item['home']->share_whole,
                'mine' => $this->money($item['mine']),
                'recorded' => $this->money($item['recorded']),
                'count' => $item['count'],
                'typed' => $item['typed'] === null ? null : $this->money($item['typed']),
                'foreign' => $item['foreign'],
            ], $r['homes']),
            /** @var list<array{id: int, home_id: int, home: string, kind: 'repair'|'insurance'|'utilities'|'management'|'tax'|'depreciation'|'price_share'|'own_rent'|'compensation', spent_on: string, amount: string, note: string|null, transaction_id: int|null}> */
            'expenses' => $r['expenses']->map(fn (RentalHomeExpense $e) => [
                'id' => $e->id,
                'home_id' => $e->rental_home_id,
                'home' => $e->home->name,
                'kind' => $e->kind,
                'spent_on' => $e->spent_on->toDateString(),
                'amount' => $this->money($e->amount_minor),
                'note' => $e->note,
                'transaction_id' => $e->transaction_id,
            ])->all(),
            /** Sayılan giderlerin toplamı: alış bedelinin %5'i kendi evinin kirasını aşamaz. */
            'expenses_total' => $this->money($r['actual']),
        ];
    }

    private function money(int $minor): string
    {
        return Money::decimal($minor, 'TRY');
    }

    /**
     * @param  Estimate|null  $e
     * @return array<string, string|null>|null
     */
    private function estimate(?array $e): ?array
    {
        return $e === null ? null : collect($e)->except('rest')->map(fn (?int $minor) => $minor === null ? null : $this->money($minor))->all();
    }
}
