<?php

namespace App\Http\Requests\Project;

use App\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Proje (ADR 0066). Güncellemede gönderilmeyen alan değişmez. */
class SaveProjectRequest extends FormRequest
{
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
        ];
    }

    /** @return array{name: string, kind: string, starts_on: string|null, ends_on: string|null} */
    public function project(): array
    {
        $data = $this->validated();

        return ['name' => (string) $data['name'], 'kind' => (string) $data['kind'], 'starts_on' => $data['starts_on'] ?? null, 'ends_on' => $data['ends_on'] ?? null];
    }

    public function attributes(): array
    {
        return ['name' => __('projects.form.name'), 'kind' => __('projects.form.kind'), 'starts_on' => __('projects.form.starts'), 'ends_on' => __('projects.form.ends')];
    }
}
