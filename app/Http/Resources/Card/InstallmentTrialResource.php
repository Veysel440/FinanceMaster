<?php

namespace App\Http\Resources\Card;

use App\Domain\Market\DecimalText;
use App\Http\Resources\Planning\Money;
use App\Services\Cards\InstallmentTrial;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Taksit denemesinin sonucu (ADR 0042). Tutarlar kartın para birimindedir.
 *
 * @phpstan-import-type Option from InstallmentTrial
 *
 * @property array{currency: string, chosen: Option, options: list<Option>, months: list<array{month: string, current: int, added: int}>, peak_before: int, limit: array{available: int, after: int}|null, base: array{lowest: array{date: string, minor: int}, first_negative: string|null, verdict: 'ok'|'tight'|'short'}, max_total: int|null, cash: array{price: int, extra: int, basis_points: int|null}|null} $resource
 */
class InstallmentTrialResource extends JsonResource
{
    public function toArray($request)
    {
        $r = $this->resource;
        $c = $r['currency'];

        return [
            /** @var 'TRY'|'USD'|'EUR' */
            'currency' => $c,
            /** Denenen taksit sayısının sonucu. */
            'chosen' => new InstallmentTrialOptionResource([...$r['chosen'], 'currency' => $c]),
            /** Yan yana seçenekler: tek çekim (1), 3, 6, 9, 12 ve denenen sayı. */
            'options' => InstallmentTrialOptionResource::collection(array_map(fn (array $o) => [...$o, 'currency' => $c], $r['options'])),
            /**
             * Aylara göre kart taksidi yükü (ay: "2027-01"): süren planlar ve bu alışverişin ekledikleri.
             *
             * @var list<array{month: string, current: string, added: string}>
             */
            'months' => array_map(fn (array $m) => [
                'month' => $m['month'], 'current' => Money::decimal($m['current'], $c), 'added' => Money::decimal($m['added'], $c),
            ], $r['months']),
            /** En yüklü ayda bugün zaten bulunan taksitler. */
            'peak_before' => Money::decimal($r['peak_before'], $c),
            /**
             * Kartın boş limiti ve alışverişten sonra kalanı; limit girilmemişse null.
             *
             * @var array{available: string, after: string}|null
             */
            'limit' => $r['limit'] === null ? null : [
                'available' => Money::decimal($r['limit']['available'], $c), 'after' => Money::decimal($r['limit']['after'], $c),
            ],
            /**
             * Bu alışveriş olmadan bakiye çizgisi.
             *
             * @var array{verdict: 'ok'|'tight'|'short', lowest: array{date: string, balance: string}, first_negative_on: string|null}
             */
            'base' => [
                'verdict' => $r['base']['verdict'],
                'lowest' => ['date' => $r['base']['lowest']['date'], 'balance' => Money::decimal($r['base']['lowest']['minor'], $c)],
                'first_negative_on' => $r['base']['first_negative'],
            ],
            /**
             * Bu taksit sayısıyla bakiyeyi eksiye düşürmeyen ve limite sığan en büyük tutar; plan zaten eksiye düşüyorsa null.
             *
             * @var string|null
             */
            'max_total' => $r['max_total'] === null ? null : Money::decimal($r['max_total'], $c),
            /**
             * Peşin fiyata göre vade farkı ve aylık oranı (yüzde, "4.25"; ayda %100'ü aşıyorsa null). Peşin fiyat verilmediyse null.
             *
             * @var array{price: string, extra: string, monthly_rate: string|null}|null
             */
            'cash' => $r['cash'] === null ? null : [
                'price' => Money::decimal($r['cash']['price'], $c),
                'extra' => Money::decimal($r['cash']['extra'], $c),
                'monthly_rate' => $r['cash']['basis_points'] === null ? null : DecimalText::fromScaled($r['cash']['basis_points'], 2),
            ],
        ];
    }
}
