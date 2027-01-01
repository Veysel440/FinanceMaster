<?php

namespace App\Http\Resources\Stock;

use App\Domain\Stocks\StockMath;
use App\Http\Requests\Stock\StockMathRequest;
use App\Http\Resources\Planning\Money;
use App\View\AssetText;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Hesaplayıcının sonucu (ADR 0097). Tutar ve yüzde ondalık metindir ("-60.0"); yalnızca istenen bölüm dolar.
 *
 * @property array{kind: string, numbers: list<int|null>} $resource
 */
class StockMathResource extends JsonResource
{
    public function toArray($request)
    {
        ['kind' => $kind, 'numbers' => $n] = $this->resource;

        return [
            /** @var 'kaldirac'|'zarar-durdur'|'oranlar'|'bedelli-bedelsiz' */
            'kind' => $kind,
            /** @var array{total: string, times: string, wipeout_percent: string, rows: list<array{change: string, left: string, percent: string}>, call: array{value: string, drop_percent: string|null}|null, debt: bool}|null */
            'leverage' => $kind === StockMathRequest::LEVERAGE ? self::leverage(StockMath::leverage((int) $n[0], (int) $n[1], $n[2])) : null,
            /** @var array{cost: string, loss: string, loss_percent: string, gain: string|null, gain_percent: string|null, reward: string|null}|null */
            'risk' => $kind === StockMathRequest::RISK ? self::risk(StockMath::risk((int) $n[0], (int) $n[1], $n[2], (int) $n[3])) : null,
            /** @var array{pe: string|null, pb: string|null, dividend_yield: string|null}|null */
            'ratios' => $kind === StockMathRequest::RATIOS ? self::ratios(StockMath::ratios((int) $n[0], $n[1], $n[2], $n[3])) : null,
            /** @var array{price: string, lots: string, bonus_lots: string, rights_lots: string, cost: string, before: string, after: string, skipped_loss: string}|null */
            'split' => $kind === StockMathRequest::SPLIT ? self::split(StockMath::split(...array_map(intval(...), $n))) : null,
        ];
    }

    /** @param  array{total: int, times: int, wipeout_points: int, rows: list<array{change: int, left: int, points: int}>, call: array{value: int, drop_points: int|null}|null}  $l */
    private static function leverage(array $l): array
    {
        return [
            'total' => self::money($l['total']), 'times' => self::decimal($l['times']), 'wipeout_percent' => self::percent($l['wipeout_points']),
            'rows' => array_map(fn (array $r) => ['change' => self::percent($r['change'] * 10), 'left' => self::money($r['left']), 'percent' => self::percent($r['points'])], $l['rows']),
            'call' => $l['call'] === null ? null : ['value' => self::money($l['call']['value']), 'drop_percent' => self::percent($l['call']['drop_points'])],
            'debt' => $l['rows'][0]['left'] < 0,
        ];
    }

    /** @param  array{cost: int, loss: int, loss_points: int, gain: int|null, gain_points: int|null, reward: int|null}  $r */
    private static function risk(array $r): array
    {
        return [
            'cost' => self::money($r['cost']), 'loss' => self::money($r['loss']), 'loss_percent' => self::percent(-$r['loss_points']),
            'gain' => $r['gain'] === null ? null : self::money($r['gain']), 'gain_percent' => self::percent($r['gain_points']), 'reward' => self::decimal($r['reward']),
        ];
    }

    /** @param  array{pe: int|null, pb: int|null, yield_points: int|null}  $r */
    private static function ratios(array $r): array
    {
        return ['pe' => self::decimal($r['pe']), 'pb' => self::decimal($r['pb']), 'dividend_yield' => self::percent($r['yield_points'])];
    }

    /** @param  array{bonus_lots: int, rights_lots: int, lots: int, cost: int, before: int, price: int, after: int, skipped_loss: int}  $s */
    private static function split(array $s): array
    {
        return [
            // Fiyat on binde birdir; burada kuruşa yuvarlanır.
            'price' => self::money(intdiv($s['price'] + 50, 100)),
            'lots' => self::decimal($s['lots']), 'bonus_lots' => self::decimal($s['bonus_lots']), 'rights_lots' => self::decimal($s['rights_lots']),
            'cost' => self::money($s['cost']), 'before' => self::money($s['before']), 'after' => self::money($s['after']), 'skipped_loss' => self::money($s['skipped_loss']),
        ];
    }

    private static function money(int $minor): string
    {
        return Money::decimal($minor, 'TRY');
    }

    /** On binde bir → "2.5". */
    private static function decimal(?int $scaled): ?string
    {
        return $scaled === null ? null : AssetText::decimal($scaled, 'en', grouped: false);
    }

    /** Binde bir → "-60.0". */
    private static function percent(?int $points): ?string
    {
        return $points === null ? null : ($points < 0 ? '-' : '').intdiv(abs($points), 10).'.'.abs($points) % 10;
    }
}
