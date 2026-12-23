<?php

namespace App\Http\Requests\Scenario;

use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\RecurringRule;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Services\Planning\Scenarios\ChangeKind;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Senaryo değişikliği (ekleme ve düzeltme). Türün kullanmadığı alanlar
 * doğrulanmaz ve boş kaydedilir. Yön (artış/azalış) ayrı verilir: web formunda
 * telefonun sayı klavyesinde eksi işareti yoktur.
 */
class SaveScenarioChangeRequest extends FormRequest
{
    use MoneyRules;

    /** Başlangıç en çok bu kadar ay ileride olabilir (en uzun dönem). */
    public const MAX_MONTHS_AHEAD = 24;

    public const MAX_INCREASE = 500;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $only = fn (callable $test) => 'exclude_unless:kind,'.implode(',', ChangeKind::where($test));
        // Yalın "required" OpenAPI'de alanı her türde zorunlu gösterirdi.
        $needed = fn (callable $test) => 'required_if:kind,'.implode(',', ChangeKind::where($test));
        $today = BusinessDate::today();
        $existing = $this->existing();
        // Eski bir değişiklik düzeltilirken geçmişte kalmış başlangıcı korunabilir.
        $earliest = $existing !== null && $existing->starts_on->lessThan($today) ? $existing->starts_on : $today;

        return [
            'kind' => ['required', Rule::enum(ChangeKind::class)],
            /** Açıklama; isteğe bağlı. */
            'label' => ['nullable', 'string', 'max:120'],
            /** Senaryonun biriminde (once_*, monthly_*, rule_amount). */
            'amount' => [$only(fn (ChangeKind $k) => $k->needsAmount()), $needed(fn (ChangeKind $k) => $k->needsAmount()), ...array_slice($this->positiveAmount(), 1)],
            /** Yüzdenin yönü (rule_percent, spending). */
            'direction' => [$only(fn (ChangeKind $k) => $k->needsPercent()), $needed(fn (ChangeKind $k) => $k->needsPercent()), 'in:up,down'],
            /** Artı tam sayı; artışta en çok 500, azalışta 100 (rule_percent, spending). */
            'percent' => [
                $only(fn (ChangeKind $k) => $k->needsPercent()), $needed(fn (ChangeKind $k) => $k->needsPercent()), 'integer', 'min:1',
                'max:'.($this->input('direction') === 'down' ? 100 : self::MAX_INCREASE),
            ],
            /** Senaryoyla aynı birimdeki düzenli işlem (rule_*). */
            'recurring_rule_id' => [
                $only(fn (ChangeKind $k) => $k->needsRule()), $needed(fn (ChangeKind $k) => $k->needsRule()), 'integer',
                Rule::exists(RecurringRule::class, 'id')->where('user_id', $this->user()->id)->where('currency', $this->scenarioCurrency()),
            ],
            /** Bugünden en çok 24 ay sonrasına. */
            'starts_on' => [
                'required', 'date_format:Y-m-d',
                'after_or_equal:'.$earliest->toDateString(),
                'before_or_equal:'.$today->addMonthsNoOverflow(self::MAX_MONTHS_AHEAD)->toDateString(),
            ],
            /** Kaç ay sürer; verilmezse dönem boyunca (once_* dışında). */
            'months' => [$only(fn (ChangeKind $k) => ! $k->isOnce()), 'nullable', 'integer', 'min:1', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['required_if' => __('validation.required')];
    }

    public function attributes(): array
    {
        return [
            'kind' => __('scenarios.change.kind'),
            'label' => __('scenarios.change.label'),
            'direction' => __('scenarios.change.direction'),
            'percent' => __('scenarios.change.percent'),
            'recurring_rule_id' => __('scenarios.change.rule'),
            'starts_on' => __('scenarios.change.startsOn'),
            'months' => __('scenarios.change.months'),
        ];
    }

    /** @return array<string, mixed> Kaydedilecek sütunlar; türün kullanmadıkları null. */
    public function columns(): array
    {
        $data = $this->validated();
        $percent = isset($data['percent']) ? (int) $data['percent'] : null;

        return [
            'kind' => $data['kind'],
            'label' => $data['label'] ?? null,
            'amount_minor' => isset($data['amount']) ? Money::parseMinor((string) $data['amount']) : null,
            'percent' => $percent !== null && $data['direction'] === 'down' ? -$percent : $percent,
            'recurring_rule_id' => $data['recurring_rule_id'] ?? null,
            'starts_on' => $data['starts_on'],
            'months' => $data['months'] ?? null,
        ];
    }

    private function scenarioCurrency(): ?string
    {
        return Scenario::whereKey($this->route('scenario'))->where('user_id', $this->user()->id)->value('currency');
    }

    private function existing(): ?ScenarioChange
    {
        return ScenarioChange::whereKey($this->route('change'))
            ->whereHas('scenario', fn ($q) => $q->whereKey($this->route('scenario'))->where('user_id', $this->user()->id))
            ->first();
    }
}
