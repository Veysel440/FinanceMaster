<?php

namespace App\Http\Requests\Debt;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\PersonalDebt;
use App\Support\BusinessDate;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Kişiyle borç ya da alacak (ADR 0043). */
class StoreDebtRequest extends FormRequest
{
    use MoneyRules;

    public const EARLIEST = '2000-01-01';

    public const LATEST = '2099-12-31';

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'person' => ['required', 'string', 'max:80'],
            /** lent: verdiğin para (alacak), borrowed: aldığın para (borç). */
            'direction' => ['required', Rule::in(PersonalDebt::DIRECTIONS)],
            'amount' => $this->positiveAmount(),
            'currency' => ['required', Rule::enum(Currency::class)],
            /** Paranın verildiği ya da alındığı gün; gelecekte olamaz. */
            'opened_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.self::EARLIEST, 'before_or_equal:'.BusinessDate::todayString()],
            /** Geri ödeme günü. */
            'due_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.self::LATEST, 'after_or_equal:opened_on'],
            'note' => ['nullable', 'string', 'max:120'],
            /**
             * Verilirse para bu hesaptan çıkar ya da bu hesaba girer; gelir ve gider sayılmaz.
             * Borçla aynı para biriminde olmalı, kredi kartı olamaz (hesap kilitliyken serviste denetlenir).
             */
            'account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
        ];
    }

    /** @return array{person: string, direction: 'lent'|'borrowed', amount_minor: int, currency: string, opened_on: string, due_on: string|null, note: string|null} */
    public function newDebt(): array
    {
        $data = $this->validated();

        return [
            'person' => (string) $data['person'],
            'due_on' => $data['due_on'] ?? null,
            'note' => $data['note'] ?? null,
            'direction' => $data['direction'] === PersonalDebt::LENT ? PersonalDebt::LENT : PersonalDebt::BORROWED,
            'amount_minor' => Money::parseMinor((string) $data['amount']),
            'currency' => (string) $data['currency'],
            'opened_on' => (string) $data['opened_on'],
        ];
    }

    public function accountId(): ?int
    {
        $id = $this->validated('account_id');

        return $id === null ? null : (int) $id;
    }

    public function attributes(): array
    {
        return [
            'person' => __('debts.person.name'), 'due_on' => __('debts.person.due'), 'note' => __('debts.person.note'), 'amount' => __('debts.person.amount'),
            'currency' => __('debts.person.currency'), 'opened_on' => __('debts.person.date'), 'account_id' => __('debts.person.account'), 'direction' => __('debts.person.direction'),
        ];
    }

    /** Düzenlenen borcun açılış günü. Başkasının ya da olmayan kayıt denetleyicide 404 olur. */
    protected function openedOn(): string
    {
        return PersonalDebt::where('user_id', $this->user()->id)->whereKey((int) $this->route('debt'))->first()?->opened_on->toDateString() ?? self::EARLIEST;
    }
}
