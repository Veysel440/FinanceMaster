<?php

namespace App\Http\Requests\Transaction;

use App\Domain\Expense\ExpenseClass;
use App\Http\Requests\Concerns\FuelFields;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\SplitRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreTransactionRequest extends FormRequest
{
    use FuelFields, MoneyRules, SplitRules {
        SplitRules::attributes as private splitAttributes;
    }

    public function authorize()
    {
        return auth()->check();
    }

    public function rules()
    {
        return [
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
            'category_id' => [
                'required', 'integer',
                Rule::exists('categories', 'id')->where(function ($query) {
                    $query->where('user_id', auth()->id())
                        ->orWhere('is_default', true);
                }),
            ],
            /** Yalnızca bu işlemin gider sınıfı; boşsa kategorinin sınıfı geçerlidir. */
            'expense_class' => ['nullable', 'string', Rule::in(ExpenseClass::values())],
            /** İşlemin ait olduğu proje (ADR 0066). */
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')->where('user_id', auth()->id())],
            'type' => 'required|in:income,expense',
            'amount' => $this->positiveAmount(),
            'date' => 'required|date',
            'description' => 'nullable|string|max:255',
            ...$this->splitRules(),
            /** Gider yakıt alışıysa izlenen araç (ADR 0090). `project_id` verilmezse gider aracın projesine yazılır. */
            'fuel_vehicle_id' => $this->fuelVehicle(),
            /** Göstergedeki kilometre; önceki tarihli kayıttan az, sonrakinden çok olamaz. */
            'fuel_km' => ['exclude_without:fuel_vehicle_id', 'required', 'integer', 'min:0', 'max:2000000'],
            /** En çok iki ondalık basamak. */
            'fuel_litres' => ['exclude_without:fuel_vehicle_id', 'required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:999.99'],
            /** Depo tam doldu; gönderilmezse dolmadı sayılır. */
            'fuel_full' => ['exclude_without:fuel_vehicle_id', 'nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [...$this->splitAttributes(), ...$this->fuelAttributes()];
    }
}
