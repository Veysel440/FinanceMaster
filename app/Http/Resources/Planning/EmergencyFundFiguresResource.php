<?php

namespace App\Http\Resources\Planning;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hedef, eksik ve fonun yettiği süre.
 *
 * @property array<string, mixed> $resource
 */
class EmergencyFundFiguresResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $m = fn (int $minor): string => Money::decimal($minor, $r['currency']);

        return [
            /** Zorunlu yaşam gideri ve kredi taksitlerinin toplamı. */
            'monthly_need' => $m($r['need_minor']),
            'target' => $m($r['target_minor']),
            'missing' => $m($r['missing_minor']),
            'percent' => (int) $r['percent'],
            'covered_months' => (int) $r['covered']['months'],
            /** Tam aylara ek gün (ay 30 gün). */
            'covered_days' => (int) $r['covered']['days'],
            'monthly_contribution' => $m($r['monthly_minor']),
            /** @var 'manual'|'autosave' */
            'contribution_source' => $r['monthly_source'],
            /** @var string|null Bu katkıyla hedefe varılacağı tahmini gün; katkı yoksa null. */
            'reached_on' => $r['reached_on']?->toDateString(),
            /** @var list<array{months: int, fund: string, covered_months: int, covered_days: int}> Katkı sürerse 6 ve 12 ay sonraki fon ve yettiği süre; katkı yoksa boş. */
            'projection' => array_map(fn (array $p) => ['months' => (int) $p['months'], 'fund' => $m($p['fund_minor']), 'covered_months' => (int) $p['covered']['months'], 'covered_days' => (int) $p['covered']['days']], $r['projection']),
        ];
    }
}
