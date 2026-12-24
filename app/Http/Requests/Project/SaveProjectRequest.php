<?php

namespace App\Http\Requests\Project;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Proje (ADR 0066). Güncellemede gönderilmeyen alan değişmez. */
class SaveProjectRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function prepareForValidation(): void
    {
        $stored = $this->route('project') === null ? null
            : Project::where('user_id', $this->user()->id)->find((int) $this->route('project'));
        if ($stored !== null) {
            $this->mergeIfMissing([
                'name' => $stored->name, 'kind' => $stored->kind,
                'starts_on' => $stored->starts_on?->toDateString(), 'ends_on' => $stored->ends_on?->toDateString(),
                'budget' => $stored->budget_minor === null ? null : Money::ofMinor($stored->budget_minor, Currency::from((string) $stored->budget_currency))->toDecimal(),
                'budget_currency' => $stored->budget_currency,
            ]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            /** limited: başı ve sonu olan (tatil), ongoing: süren (araba). */
            'kind' => ['required', 'string', Rule::in(Project::KINDS)],
            'starts_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31'],
            /** Geçtiyse proje bitmiş sayılır. */
            'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:2099-12-31', 'after_or_equal:starts_on'],
            /** limited: projenin toplam, ongoing: her takvim ayının bütçesi. null bütçeyi kaldırır. */
            'budget' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
            /** Bütçenin para birimi; gönderilmezse kullanıcınınki. Yalnızca bu birimdeki işlemler sayılır. */
            'budget_currency' => ['nullable', Rule::enum(Currency::class)],
        ];
    }

    /** @return array{name: string, kind: string, starts_on: string|null, ends_on: string|null, budget_minor: int|null, budget_currency: string|null} */
    public function project(): array
    {
        $data = $this->validated();

        $budget = isset($data['budget']) ? Money::parseMinor($data['budget']) : null;

        return [
            'name' => (string) $data['name'], 'kind' => (string) $data['kind'], 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null,
            'budget_minor' => $budget, 'budget_currency' => $budget === null ? null : (string) ($data['budget_currency'] ?? $this->user()->currency),
        ];
    }

    public function attributes(): array
    {
        return ['name' => __('projects.form.name'), 'kind' => __('projects.form.kind'), 'starts_on' => __('projects.form.starts'), 'ends_on' => __('projects.form.ends'), 'budget' => __('projects.form.budget'), 'budget_currency' => __('projects.form.currency')];
    }
}
