<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Bir yakıt giderinin litresi ve kilometresi (ADR 0090). Günü ve tutarı giderindir.
 *
 * @property int $vehicle_id
 * @property int $transaction_id
 * @property int $odometer_km Pompadaki kilometre göstergesi.
 * @property int $centilitres Litrenin yüzde biri; pompa iki basamak yazar.
 * @property bool $is_full Depo tam dolduruldu; tüketim iki dolu depo arasından hesaplanır.
 */
class FuelFill extends Model
{
    protected $fillable = ['vehicle_id', 'transaction_id', 'odometer_km', 'centilitres', 'is_full'];

    protected $casts = ['odometer_km' => 'integer', 'centilitres' => 'integer', 'is_full' => 'boolean'];

    /** @return BelongsTo<Vehicle, $this> */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /** @return BelongsTo<Transaction, $this> */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /** İki basamaklı ondalık metin ("38.45"). */
    public function litres(): string
    {
        return sprintf('%d.%02d', intdiv($this->centilitres, 100), $this->centilitres % 100);
    }

    /**
     * Formdan gelen yakıt bilgisini giderle eşitler; araç seçilmediyse ya da işlem gider değilse kaydı kaldırır.
     *
     * @param  array{vehicle_id: int, odometer_km: int, centilitres: int, is_full: bool}|null  $fuel
     */
    public static function sync(Transaction $transaction, ?array $fuel): void
    {
        if ($fuel === null || $transaction->type !== 'expense') {
            self::where('transaction_id', $transaction->id)->delete();

            return;
        }
        self::updateOrCreate(['transaction_id' => $transaction->id], $fuel);
    }
}
