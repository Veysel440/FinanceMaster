<?php

namespace App\Http\Requests\Web;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\PersonalDebt;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Kişiyle borç (ADR 0043). Düzenlemede tutar, gün ve hesap değişmez; yanlışsa kayıt silinip yeniden yazılır. */
class SaveDebtForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    public const EARLIEST = '2000-01-01';

    public const LATEST = '2099-12-31';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['amount'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $details = [
            'person' => ['required', 'string', 'max:80'],
            'due_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.self::LATEST],
            'note' => ['nullable', 'string', 'max:120'],
        ];
        if ($this->route('debt') !== null) {
            // Başkasının ya da olmayan kayıt denetleyicide 404 olur.
            $details['due_on'][] = 'after_or_equal:'.($this->debt()?->opened_on->toDateString() ?? self::EARLIEST);

            return $details;
        }
        $details['due_on'][] = 'after_or_equal:opened_on';

        return [
            ...$details,
            'direction' => ['required', Rule::in(PersonalDebt::DIRECTIONS)],
            'amount' => $this->positiveAmount(),
            'currency' => ['required', Rule::enum(Currency::class)],
            'opened_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            // Birim ve tür, hesap kilitliyken serviste denetlenir.
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
        ];
    }

    /** @return array{person: string, direction: 'lent'|'borrowed', amount_minor: int, currency: string, opened_on: string, due_on: string|null, note: string|null} */
    public function newDebt(): array
    {
        $data = $this->validated();

        return [
            ...$this->details(),
            'direction' => $data['direction'] === PersonalDebt::LENT ? PersonalDebt::LENT : PersonalDebt::BORROWED,
            'amount_minor' => Money::parseMinor((string) $data['amount']),
            'currency' => (string) $data['currency'],
            'opened_on' => (string) $data['opened_on'],
        ];
    }

    /** @return array{person: string, due_on: string|null, note: string|null} */
    public function details(): array
    {
        $data = $this->validated();

        return ['person' => (string) $data['person'], 'due_on' => $data['due_on'] ?? null, 'note' => $data['note'] ?? null];
    }

    public function attributes(): array
    {
        return [
            'person' => __('debts.person.name'), 'due_on' => __('debts.person.due'), 'note' => __('debts.person.note'), 'amount' => __('debts.person.amount'),
            'currency' => __('debts.person.currency'), 'opened_on' => __('debts.person.date'), 'account_id' => __('debts.person.account'), 'direction' => __('debts.person.direction'),
        ];
    }

    private function debt(): ?PersonalDebt
    {
        return PersonalDebt::where('user_id', $this->user()->id)->whereKey((int) $this->route('debt'))->first();
    }
}
