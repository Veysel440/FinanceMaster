<?php

namespace App\Services\Stocks;

use App\Domain\Portfolio\Trade;
use App\Domain\Stocks\PriceLevels;
use App\Models\StockEvent;
use App\Models\StockLevel;
use App\Services\Portfolio\Asset;
use App\Support\BusinessDate;

/** Kullanıcının hisselerine yazdığı destek, direnç, hedef ve zarar durdur (ADR 0080). */
final class StockLevels
{
    /** @return array<int, PriceLevels> Hisse → seviyeler, sonraki bölünmelere göre çevrilmiş. */
    public function for(int $userId, ?int $stockId = null): array
    {
        $rows = StockLevel::where('user_id', $userId)->when($stockId !== null, fn ($q) => $q->where('stock_id', $stockId))->get();
        if ($rows->isEmpty()) {
            return [];
        }
        $splits = StockEvent::where('user_id', $userId)->whereIn('stock_id', $rows->pluck('stock_id'))->where('split_on', '>', $rows->min('set_on'))
            ->orderBy('split_on')->get()->groupBy('stock_id');

        $levels = [];
        foreach ($rows as $row) {
            $levels[$row->stock_id] = PriceLevels::on(
                $row->set_on->toDateString(), $row->only(PriceLevels::NAMES), array_values(($splits[$row->stock_id] ?? collect())->map->toEntry()->all()),
            );
        }

        return $levels;
    }

    /**
     * Seviyeleri bugünün fiyatına göre yazar; hepsi boşsa satır silinir.
     *
     * @param  array<string, int|null>  $prices
     */
    public function save(int $userId, int $stockId, array $prices): void
    {
        $own = ['user_id' => $userId, 'stock_id' => $stockId];
        if (array_filter($prices) === []) {
            StockLevel::where($own)->delete();

            return;
        }
        StockLevel::upsert([[...$own, 'set_on' => BusinessDate::todayString(), ...$prices]], ['user_id', 'stock_id'], ['set_on', ...PriceLevels::NAMES]);
    }

    /** Eldekinin hepsi bu fiyattan satılsa maliyete göre sonuç, kuruş. Komisyon sayılmaz; süren hak dâhildir. */
    public static function resultAt(Asset $asset, int $price): int
    {
        $rights = ($asset->rights['open'] ?? false) ? Trade::worth($asset->rights['left'], max(0, $price - $asset->rights['price'])) : 0;

        return Trade::worth($asset->quantity(), $price) + $rights - $asset->cost();
    }
}
