<?php

namespace App\Services\Vehicles;

use App\Models\FuelFill;
use App\Models\Transaction;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection;

/**
 * Aracın tüketimi ve kilometre başına maliyeti (ADR 0090). Hepsi tam sayıdır.
 *
 * Tüketim iki dolu depo arasındadır: ilk dolumun yakıtı önceki yolda harcanmıştır, sayılmaz;
 * aradaki eksik dolumlar toplama girer.
 */
final class FuelReport
{
    /**
     * average ve latest 100 km'de litrenin onda biridir; per_km yakıtın, total_per_km projedeki bütün giderlerin alt birimidir.
     *
     * @return array{fills: Collection<int, FuelFill>, average: int|null, latest: int|null, km: int, currency: string|null, per_km: int|null, total_per_km: int|null, total_km: int}
     */
    public static function of(Vehicle $vehicle): array
    {
        $fills = FuelFill::where('vehicle_id', $vehicle->id)
            ->whereHas('transaction', fn ($q) => $q->where('type', 'expense'))
            ->with(['transaction' => fn ($q) => $q->withReversed()])
            ->orderBy('odometer_km')->orderBy('id')->get()
            // Tümüyle geri alınan alış yapılmamış sayılır.
            ->filter(fn (FuelFill $f) => self::net($f->transaction) > 0)->values();

        $full = $fills->filter(fn (FuelFill $f) => $f->is_full)->keys();
        $currencies = $fills->map(fn (FuelFill $f) => $f->transaction->currency)->unique();
        $currency = $currencies->count() === 1 ? $currencies->first() : null;
        [$first, $last] = [$full->first(), $full->last()];
        [$km, $litres, $cost] = $full->count() > 1 ? self::between($fills, $first, $last) : [0, 0, 0];
        [$latestKm, $latestLitres] = $full->count() > 1 ? self::between($fills, $full[$full->count() - 2], $last) : [0, 0];
        $totalKm = $fills->count() > 1 ? $fills->last()->odometer_km - $fills->first()->odometer_km : 0;

        return [
            'fills' => $fills,
            'average' => self::ratio($litres * 10, $km),
            'latest' => self::ratio($latestLitres * 10, $latestKm),
            'km' => $km,
            'currency' => $currency,
            'per_km' => $currency === null ? null : self::ratio($cost, $km),
            'total_per_km' => $currency === null || $vehicle->project_id === null ? null : self::ratio(self::spent($vehicle, $fills, $currency), $totalKm),
            'total_km' => $totalKm,
        ];
    }

    /**
     * @param  Collection<int, FuelFill>  $fills
     * @return array{int, int, int} Yol (km), yakıt (santilitre), tutar.
     */
    private static function between(Collection $fills, int $from, int $to): array
    {
        $used = $fills->slice($from + 1, $to - $from);

        return [
            $fills[$to]->odometer_km - $fills[$from]->odometer_km,
            (int) $used->sum('centilitres'),
            (int) $used->sum(fn (FuelFill $f) => self::net($f->transaction)),
        ];
    }

    /**
     * İlk kayıttan sonraki günden son kaydın gününe kadar projeye yazılan giderler eksi iadeler; iade
     * sonradan gelse de asıl giderinden düşülür. Projeye bağlanmamış yakıt kaydı da sayılır; ilk alış,
     * yakıtı önceki yolda harcandığı için sayılmaz.
     *
     * @param  Collection<int, FuelFill>  $fills
     */
    private static function spent(Vehicle $vehicle, Collection $fills, string $currency): int
    {
        $ids = $fills->pluck('transaction_id')->all();

        return (int) Transaction::where('user_id', $vehicle->user_id)->where('currency', $currency)
            ->where('date', '>', $fills->first()->transaction->date->toDateString())
            ->where('date', '<=', $fills->last()->transaction->date->toDateString())
            ->where(fn ($q) => $q->where('project_id', $vehicle->project_id)->orWhereIn('id', $ids))
            ->where('amount_minor', '>', 0)
            ->toBase()->selectRaw('COALESCE(SUM(CASE WHEN type = \'income\' THEN -amount_minor ELSE '.Transaction::remaining().' END), 0) as total')->value('total');
    }

    private static function net(Transaction $transaction): int
    {
        return $transaction->amount->minor - $transaction->reversedMinor();
    }

    /** Yarımda yukarı yuvarlanan bölme; yol yoksa null. */
    private static function ratio(int $value, int $km): ?int
    {
        return $km <= 0 ? null : intdiv(2 * $value + $km, 2 * $km);
    }
}
