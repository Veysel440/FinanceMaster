<?php

namespace App\Http\Requests\Vehicle;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Project;
use App\Models\Vehicle;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Araç: ekleme ve düzeltme (ADR 0089). */
class SaveVehicleRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = (int) $this->user()?->id;
        $creating = $this->route('vehicle') === null;
        // Geçmiş gün de yazılabilir: süresi geçmiş muayene böyle görünür.
        $day = ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'];

        return [
            'name' => ['bail', 'required', 'string', 'max:80', function (string $attribute, mixed $value, Closure $fail) use ($creating, $userId) {
                if ($creating && Vehicle::where('user_id', $userId)->count() >= Vehicle::MAX_PER_USER) {
                    $fail(__('vehicle.form.limit', ['max' => Vehicle::MAX_PER_USER]));
                }
            }],
            /** Aracın giderlerini toplayan süren (`ongoing`) proje. */
            'project_id' => ['bail', 'nullable', 'integer', Rule::exists(Project::class, 'id')->where('user_id', $userId)->where('kind', Project::ONGOING)],
            /** Bu araç için MTV ödeniyor. */
            'mtv' => ['required', 'boolean'],
            /** Bir MTV taksiti, TL. */
            'mtv_amount' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
            'inspection_on' => $day,
            'exhaust_on' => $day,
            'insurance_on' => $day,
            'casco_on' => $day,
        ];
    }

    /** @return array<string, mixed> */
    public function vehicle(): array
    {
        $data = $this->validated();
        $amount = $data['mtv_amount'] ?? null;
        unset($data['mtv_amount']);

        return [...$data, 'mtv_minor' => $amount === null ? null : Money::parseMinor($amount)];
    }

    public function attributes(): array
    {
        return collect(['name', 'project_id', 'mtv', 'mtv_amount', ...array_keys(Vehicle::DATES)])
            ->mapWithKeys(fn (string $field) => [$field => __('vehicle.form.fields.'.$field)])->all();
    }
}
