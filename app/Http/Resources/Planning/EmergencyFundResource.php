<?php

namespace App\Http\Resources\Planning;

use App\Models\EmergencyFundSetting;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Acil durum fonu; tutarlar ondalık metindir.
 *
 * @property array<string, mixed> $resource
 */
class EmergencyFundResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        /** @var EmergencyFundSetting $s */
        $s = $r['settings'];
        $c = (string) $r['currency'];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** @var 'ok'|'needs_expense' */
            'status' => $r['status'],
            'settings' => [
                'target_months' => (int) $s->target_months,
                /** @var string|null */
                'monthly_expense' => $s->expense_minor === null ? null : Money::decimal($s->expense_minor, $c),
                /** @var string|null */
                'monthly_contribution' => $s->monthly_minor === null ? null : Money::decimal($s->monthly_minor, $c),
                /** @var string|null */
                'other_savings' => $s->extra_minor === null ? null : Money::decimal($s->extra_minor, $c),
                /** @var list<int> */
                'account_ids' => $r['account_ids'],
                /** @var list<string> */
                'assets' => $s->assets ?? [],
                /** @var int|null Kullanıcının açtığı bağlı hedef. */
                'goal_id' => $r['goal']?->id,
            ],
            /** Hemen kullanılabilecek birikim: seçilen hesaplar, portföy varlıkları ve elle yazılan tutar. */
            'fund' => Money::decimal($r['fund_minor'], $c),
            /** Fonun bir bölümü piyasa fiyatına bağlı; tutar yaklaşıktır. */
            'approximate' => (bool) $r['approximate'],
            'expense' => [
                /** @var string|null Aylık zorunlu yaşam gideri (kredi hariç). */
                'monthly' => $r['expense']['minor'] === null ? null : Money::decimal($r['expense']['minor'], $c),
                /** @var 'manual'|'records'|'missing' */
                'source' => $r['expense']['source'],
                /** Ortalaması alınan kayıtlı tam ay sayısı. */
                'months' => (int) $r['expense']['months'],
                /** Bu aylarda sınıfı seçilmemiş giderin payı; yüksekse zorunlu gider eksik olabilir. */
                'unclassified_percent' => (int) $r['expense']['unclassified_percent'],
                /** @var list<array{month: string, amount: string}> Kayıtlı tam ayların zorunlu gideri, eskiden yeniye (en çok 12 ay). */
                'history' => array_map(fn (string $month, int $minor) => ['month' => $month, 'amount' => Money::decimal($minor, $c)], array_keys($r['expense']['history']), $r['expense']['history']),
                /** @var array{recent: string, before: string}|null Son üç kayıtlı ay ile ondan önceki üç ayın ortalaması; altı aydan az kayıtta null. */
                'change' => $r['expense']['change'] === null ? null : ['recent' => Money::decimal($r['expense']['change']['recent'], $c), 'before' => Money::decimal($r['expense']['change']['before'], $c)],
            ],
            'loan_installments' => Money::decimal($r['loans_minor'], $c),
            'figures' => $r['status'] === 'ok' ? new EmergencyFundFiguresResource($r) : null,
        ];
    }
}
