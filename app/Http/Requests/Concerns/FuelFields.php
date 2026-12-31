<?php

namespace App\Http\Requests\Concerns;

use App\Domain\Money\Money;
use App\Http\Support\AmountInput;
use App\Models\FuelFill;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** İşlem formundaki yakıt alanları (ADR 0090): araç, kilometre, litre, dolu depo. Araç seçilmezse öbürleri yok sayılır. */
trait FuelFields
{
    private const FUEL = ['fuel_vehicle_id', 'fuel_km', 'fuel_litres', 'fuel_full'];

    protected function normalizeFuel(): void
    {
        foreach (['fuel_km', 'fuel_litres'] as $field) {
            if ($this->has($field)) {
                $this->merge([$field => AmountInput::normalize($this->input($field))]);
            }
        }
    }

    /** @return array<string, list<mixed>> */
    protected function fuelRules(): array
    {
        return [
            'fuel_vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where('user_id', $this->user()->id)],
            'fuel_km' => ['exclude_without:fuel_vehicle_id', 'required', 'integer', 'min:0', 'max:2000000'],
            'fuel_litres' => ['exclude_without:fuel_vehicle_id', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999.99'],
            'fuel_full' => ['exclude_without:fuel_vehicle_id', 'nullable', 'boolean'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            $data = $validator->getData();
            if ($validator->errors()->isNotEmpty() || empty($data['fuel_vehicle_id'])) {
                return;
            }
            // Gösterge geri gitmez: yazım hatası burada yakalanır. Aynı günün kayıtları karşılaştırılmaz.
            $day = date('Y-m-d', (int) strtotime((string) $data['date']));
            $others = fn (string $operator) => FuelFill::where('vehicle_id', $data['fuel_vehicle_id'])
                ->whereHas('transaction', fn (Builder $q) => $q->where('date', $operator, $day)->whereKeyNot((int) $this->route('transaction')));
            $low = $others('<')->max('odometer_km');
            $high = $others('>')->min('odometer_km');
            if ($low !== null && $data['fuel_km'] < $low) {
                $validator->errors()->add('fuel_km', __('vehicle.fuel.kmLow', ['km' => $low]));
            } elseif ($high !== null && $data['fuel_km'] > $high) {
                $validator->errors()->add('fuel_km', __('vehicle.fuel.kmHigh', ['km' => $high]));
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...parent::attributes(), ...collect(self::FUEL)->mapWithKeys(fn (string $f) => [$f => __('vehicle.fuel.fields.'.$f)])->all()];
    }

    /** İşlemin kendi alanları, yakıt hariç. */
    public function transactionData(): array
    {
        return Arr::except($this->validated(), self::FUEL);
    }

    /** @return array{vehicle_id: int, odometer_km: int, centilitres: int, is_full: bool}|null */
    public function fuel(): ?array
    {
        $data = $this->validated();
        if (empty($data['fuel_vehicle_id'])) {
            return null;
        }

        return [
            'vehicle_id' => (int) $data['fuel_vehicle_id'], 'odometer_km' => (int) $data['fuel_km'],
            // Litre de iki basamaklı ondalıktır; aynı tam sayı çevirici kullanılır.
            'centilitres' => Money::parseMinor((string) $data['fuel_litres']), 'is_full' => (bool) ($data['fuel_full'] ?? false),
        ];
    }
}
