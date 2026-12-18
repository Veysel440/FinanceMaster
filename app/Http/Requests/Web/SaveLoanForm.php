<?php

namespace App\Http\Requests\Web;

use App\Domain\Debt\LoanSchedule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Http\Requests\Concerns\NormalizesLocalAmounts;
use App\Models\Account;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Services\NetWorth\ItemKind;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/**
 * Kredi (ADR 0043). Faiz oranı sorulmaz; tutar, taksit ve sayıdan çıkar.
 * Düzenlemede yalnızca ad, hesap ve kategori değişir.
 */
class SaveLoanForm extends FormRequest
{
    use MoneyRules;
    use NormalizesLocalAmounts;

    /** İlk taksit en çok bu kadar ay sonra olabilir (ödemesiz dönem). */
    public const MAX_MONTHS_AHEAD = 12;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    protected function localAmountFields(): array
    {
        return ['amount', 'installment'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $userId = $this->user()->id;
        $details = [
            'name' => ['required', 'string', 'max:80'],
            'account_id' => ['required', 'integer', $this->payingAccount()],
            // Boşsa "Kredi faizi" kategorisi kullanılır, yoksa açılır.
            'category_id' => ['nullable', 'integer', Rule::exists('categories', 'id')->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))],
        ];
        if ($this->route('loan') !== null) {
            return $details;
        }
        $today = BusinessDate::today();

        return [
            ...$details,
            'amount' => $this->positiveAmount(),
            'installment' => $this->positiveAmount(),
            'installment_count' => ['required', 'integer', 'min:1', 'max:'.LoanSchedule::MAX_COUNT],
            'first_due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.SaveDebtForm::EARLIEST, 'before_or_equal:'.$today->addMonthsNoOverflow(self::MAX_MONTHS_AHEAD)->toDateString()],
            'opened_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.SaveDebtForm::EARLIEST, 'before_or_equal:'.$today->toDateString(), 'before_or_equal:first_due_on'],
            'deposit_account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
            'post_past' => ['nullable', 'boolean'],
            'replaces_id' => ['nullable', 'integer', Rule::exists(NetWorthItem::class, 'id')->where('user_id', $userId)->whereNull('closed_on')
                ->whereIn('kind', [ItemKind::Loan->value, ItemKind::OtherDebt->value])],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty() || $this->route('loan') !== null) {
                return;
            }
            try {
                new LoanSchedule(Money::parseMinor((string) $this->input('amount')), Money::parseMinor((string) $this->input('installment')), $this->integer('installment_count'));
            } catch (InvalidArgumentException) {
                $total = Money::parseMinor((string) $this->input('installment')) * $this->integer('installment_count');
                $validator->errors()->add('installment', __('debts.error.'.($total < Money::parseMinor((string) $this->input('amount')) ? 'totalTooSmall' : 'rateTooHigh')));
            }
        }];
    }

    /** @return array{account_id: int, category_id: int, name: string, currency: string, principal_minor: int, installment_minor: int, installment_count: int, paid_count: int, opened_on: string, first_due_on: string} */
    public function newLoan(int $categoryId): array
    {
        $data = $this->validated();
        $first = CarbonImmutable::parse((string) $data['first_due_on']);
        $today = BusinessDate::todayString();
        $count = (int) $data['installment_count'];

        $paid = 0;
        while (! $this->boolean('post_past') && $paid < $count && $first->addMonthsNoOverflow($paid)->toDateString() < $today) {
            $paid++;
        }

        return [
            ...$this->details($categoryId),
            'currency' => (string) Account::whereKey((int) $data['account_id'])->value('currency'),
            'principal_minor' => Money::parseMinor((string) $data['amount']),
            'installment_minor' => Money::parseMinor((string) $data['installment']),
            'installment_count' => $count,
            'paid_count' => $paid,
            'opened_on' => (string) ($data['opened_on'] ?? min($today, $first->subMonthNoOverflow()->toDateString())),
            'first_due_on' => (string) $data['first_due_on'],
        ];
    }

    /** @return array{name: string, account_id: int, category_id: int} */
    public function details(int $categoryId): array
    {
        return ['name' => (string) $this->validated('name'), 'account_id' => (int) $this->validated('account_id'), 'category_id' => $categoryId];
    }

    public function optionalId(string $field): ?int
    {
        $id = $this->validated($field);

        return $id === null ? null : (int) $id;
    }

    public function attributes(): array
    {
        return [
            'name' => __('debts.loan.name'), 'amount' => __('debts.loan.amount'), 'installment' => __('debts.loan.installment'),
            'installment_count' => __('debts.loan.count'), 'first_due_on' => __('debts.loan.firstDue'), 'opened_on' => __('debts.loan.opened'),
            'account_id' => __('debts.loan.account'), 'category_id' => __('debts.loan.category'), 'deposit_account_id' => __('debts.loan.deposit'),
            'replaces_id' => __('debts.loan.replaces'),
        ];
    }

    /** Kullanıcının hesabı; düzenlemede bağlı hesap arşivlenmiş olsa da seçili kalabilir. */
    private function payingAccount(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $account = Account::where('user_id', $this->user()->id)->whereKey((int) $value)->first();
            if ($account === null || $account->isCreditCard() || ($account->isArchived() && (int) $this->loan()?->account_id !== $account->id)) {
                $fail(__('debts.error.payingAccount'));
            }
        };
    }

    private function loan(): ?Loan
    {
        $id = $this->route('loan');

        return $id === null ? null : Loan::where('user_id', $this->user()->id)->whereKey((int) $id)->first();
    }
}
