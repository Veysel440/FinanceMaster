<?php

namespace App\Actions\Transactions;

use App\Models\FuelFill;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** İşlemi ve yakıt bilgisini tek veritabanı işleminde yazar (ADR 0090); web ve API aynı yolu kullanır. */
class SaveTransactionWithFuel
{
    public function __construct(private CreateTransaction $create, private UpdateTransaction $update) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array{vehicle_id: int, odometer_km: int, centilitres: int, is_full: bool}|null  $fuel
     */
    public function create(int $userId, array $data, ?array $fuel): Transaction
    {
        return DB::transaction(function () use ($userId, $data, $fuel) {
            if ($fuel !== null && $data['type'] === 'expense') {
                // Projesi seçilmeyen yakıt aracın projesine yazılır: aylık maliyet eksik kalmasın.
                $data['project_id'] ??= Project::idFor(Vehicle::with('project')->findOrFail($fuel['vehicle_id'])->project, CarbonImmutable::parse((string) $data['date'])->toDateString());
            }
            $transaction = $this->create->handle($userId, $data);
            FuelFill::sync($transaction, $fuel);

            return $transaction;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{vehicle_id: int, odometer_km: int, centilitres: int, is_full: bool}|false|null  $fuel  null kaydı kaldırır, false dokunmaz.
     */
    public function update(Transaction $transaction, array $data, array|false|null $fuel): void
    {
        DB::transaction(function () use ($transaction, $data, $fuel) {
            $this->update->handle($transaction, $data);
            // Gelire çevrilen işlemde yakıt bilgisi kalmaz; taksit ve kredi işlemine yazılmaz.
            if (($fuel !== false || $transaction->type !== 'expense') && $transaction->managedBy() === null) {
                FuelFill::sync($transaction, $fuel ?: null);
            }
        });
    }
}
