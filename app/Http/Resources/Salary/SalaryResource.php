<?php

namespace App\Http\Resources\Salary;

use App\Http\Resources\Planning\Money;
use App\Models\RecurringRule;
use App\Models\SalaryEntry;
use App\Services\Salary\SalaryReport;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Bu yılın maaş hesabı (ADR 0100, 0101). Tutarlar TL'dir; bordronun yerine geçmez.
 *
 * @phpstan-import-type Report from SalaryReport
 *
 * @property Report $resource
 */
class SalaryResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $rows = $r['rows'];
        $sum = fn (string $key) => $this->money(array_sum(array_column($rows, $key)));
        $linked = $r['linked'];

        return [
            /** @var int */
            'year' => $r['year'],
            /** @var int Bu ay, 1-12. */
            'month' => $r['month'],
            /** @var bool Yılın asgari ücreti ve vergi dilimleri biliniyor; bilinmiyorsa hesap yapılmaz ve kayıt yazılmaz. */
            'known' => $r['known'],
            /**
             * Ödeme olan aylar. `premium` SGK ve işsizlik primi, `taxes` gelir ve damga vergisi, `rate` ay sonunda girilen dilimin yüzdesi.
             *
             * @var list<array{month: int, gross: string, premium: string, taxes: string, rate: int, net: string}>
             */
            'months' => array_map(fn (int $month, array $row) => [
                'month' => $month,
                'gross' => $this->money($row['gross']),
                'premium' => $this->money($row['premium']),
                'taxes' => $this->money($row['tax'] + $row['stamp']),
                'rate' => $row['rate'],
                'net' => $this->money($row['net']),
            ], array_keys($rows), $rows),
            /**
             * Yılın toplamları: `tax` gelir vergisi, `exempt` asgari ücret istisnası sayesinde alınmayan vergi.
             *
             * @var array{gross: string, net: string, tax: string, exempt: string}
             */
            'totals' => ['gross' => $sum('gross'), 'net' => $sum('net'), 'tax' => $sum('tax'), 'exempt' => $sum('exempt')],
            /** @var string|null Yıllık beyan gerekebiliyorsa martta çıkacak yaklaşık ek vergi ("0.00" olabilir); gerekmiyorsa null. */
            'return_extra' => ($r['return']['needed'] ?? false) ? $this->money($r['return']['extra']) : null,
            /**
             * Yazılan brüt tutarlar, yenisi önce. `salary` o aydan başlayıp sonraki kayda kadar sürer (0: maaş yok), `extra` yalnızca o aydır.
             *
             * @var list<array{id: int, month: string, kind: 'salary'|'extra', gross: string, new_job: bool}>
             */
            'entries' => $r['entries']->map(fn (SalaryEntry $e) => [
                'id' => $e->id,
                'month' => $e->month->format('Y-m'),
                'kind' => $e->kind,
                'gross' => $this->money($e->gross_minor),
                'new_job' => $e->new_job,
            ])->all(),
            /**
             * Bağlı düzenli gelir; yoksa null. `amount` gelirde yazan, `net` sıradaki ödeme günü (`next_on`) için hesaplanan tutar.
             * `state`: `next` net farklı, `POST /salary/link/apply` ile onaylanabilir; `current` aynı; `stopped` o ay maaş yok; `unknown` o ay
             * hesaplanamıyor; `paused` gelir durdurulmuş ya da bitmiş; `unfit` gelir artık sabit tutarlı aylık TL gelir değil.
             *
             * @var array{name: string, previous_month: bool, state: 'paused'|'unfit'|'unknown'|'stopped'|'current'|'next', next_on: string|null, amount: string, net: string|null}|null
             */
            'link' => $linked === null ? null : [
                'name' => self::name($linked['link']->rule),
                'previous_month' => $linked['link']->previous_month,
                'state' => $linked['state'],
                'next_on' => $linked['next']?->toDateString(),
                'amount' => Money::decimal($linked['link']->rule->amount->minor, $linked['link']->rule->currency),
                'net' => $linked['net'] === null ? null : $this->money($linked['net']),
            ],
            /** @var list<array{id: int, name: string, amount: string}> Bağlanabilecek düzenli gelirler; maaş yazılmadıysa ya da bağlıysa boş. */
            'candidates' => $r['candidates']->map(fn (RecurringRule $rule) => ['id' => $rule->id, 'name' => self::name($rule), 'amount' => $this->money($rule->amount->minor)])->all(),
        ];
    }

    private static function name(RecurringRule $rule): string
    {
        return $rule->description ?: ($rule->category->name ?? '—');
    }

    private function money(int $minor): string
    {
        return Money::decimal($minor, 'TRY');
    }
}
