<?php

namespace App\Http\Requests\Scenario;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Models\RecurringRule;
use App\Services\Planning\Scenarios\Scenarios;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Yeni senaryo: ad boşsa şablonun adı kullanılır. Birim, açık hesaplardan birinin birimidir. */
class StoreScenarioRequest extends FormRequest
{
    use MoneyRules;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Boşsa şablonun adı, kullanıcının dilinde. */
            'name' => ['nullable', 'string', 'max:80'],
            /** Şablon ilk değişikliği de ekler; gelir şablonları en büyük düzenli geliri kullanır. */
            'template' => ['required', Rule::in(Scenarios::TEMPLATES)],
            /** Açık hesaplardan birinin para birimi. */
            'currency' => ['required', 'string', Rule::enum(Currency::class), Rule::exists(Account::class, 'currency')->where('user_id', $this->user()->id)->whereNull('archived_at')],
            /** Tutar isteyen şablonlarda; verilmezse değişiklik eklenmez. */
            'amount' => ['nullable', ...array_slice($this->positiveAmount(), 1)],
            /** Yüzde isteyen şablonlarda; yönünü şablon belirler. */
            'percent' => ['nullable', 'integer', 'min:1', 'max:'.(in_array($this->input('template'), ['salary_cut', 'cut_spending'], true) ? 100 : SaveScenarioChangeRequest::MAX_INCREASE)],
            'months' => ['nullable', 'integer', 'min:1', 'max:120'],
            /** Kural isteyen şablonlarda (rent_increase, cancel_subscription). */
            'recurring_rule_id' => ['nullable', 'integer', Rule::exists(RecurringRule::class, 'id')->where('user_id', $this->user()->id)->where('currency', $this->input('currency'))->where('type', 'expense')],
        ];
    }

    /** @return array{amount_minor: int|null, percent: int|null, months: int|null, recurring_rule_id: int|null} Şablonun kullandıkları. */
    public function options(): array
    {
        $data = $this->validated();
        $fields = Scenarios::TEMPLATE_FIELDS[$data['template']] ?? [];
        $value = fn (string $field, string $key) => in_array($field, $fields, true) && isset($data[$key]) ? $data[$key] : null;
        $int = fn (string $field, string $key) => ($v = $value($field, $key)) === null ? null : (int) $v;

        return [
            'amount_minor' => ($amount = $value('amount', 'amount')) === null ? null : Money::parseMinor((string) $amount),
            'percent' => $int('percent', 'percent'),
            'months' => $int('months', 'months'),
            'recurring_rule_id' => $int('rule', 'recurring_rule_id'),
        ];
    }

    public function attributes(): array
    {
        return ['template' => __('scenarios.form.template'), 'percent' => __('scenarios.change.percent'), 'months' => __('scenarios.change.months'), 'recurring_rule_id' => __('scenarios.change.rule')];
    }
}
