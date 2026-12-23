<?php

namespace App\Http\Requests\Debt;

use App\Domain\Debt\LoanSchedule;
use App\Domain\Money\Money;
use App\Http\Requests\Concerns\MoneyRules;
use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Services\CategoryService;
use App\Services\NetWorth\ItemKind;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Validator;
use InvalidArgumentException;

/** Kredi (ADR 0043). Faiz oranı sorulmaz; tutar, taksit ve sayıdan çıkar. */
class StoreLoanRequest extends FormRequest
{
    use MoneyRules;

    /** İlk taksit en çok bu kadar ay sonra olabilir (ödemesiz dönem). */
    public const MAX_MONTHS_AHEAD = 12;

    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            /** Taksitlerin çıkacağı hesap; kredinin para birimi bu hesabınkidir. Kredi kartı olamaz. */
            'account_id' => ['required', 'integer', $this->payingAccount()],
            /** Faizin yazılacağı gider kategorisi. Boşsa "Kredi faizi" kategorisi kullanılır, yoksa açılır. */
            'category_id' => ['nullable', 'integer', $this->usableCategory()],
            /** Kullanılan kredi tutarı. */
            'amount' => $this->positiveAmount(),
            /** Bankaya her ay ödenen taksit (faiz ve vergiler dahil). */
            'installment' => $this->positiveAmount(),
            'installment_count' => ['required', 'integer', 'min:1', 'max:'.LoanSchedule::MAX_COUNT],
            /** İlk taksitin günü; geçmişte ya da en çok 12 ay ileride olabilir. */
            'first_due_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.StoreDebtRequest::EARLIEST, 'before_or_equal:'.BusinessDate::today()->addMonthsNoOverflow(self::MAX_MONTHS_AHEAD)->toDateString()],
            /** Kredinin kullanıldığı gün; verilmezse ilk taksitten bir ay önce (en geç bugün). */
            'opened_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.StoreDebtRequest::EARLIEST, 'before_or_equal:'.BusinessDate::todayString(), 'before_or_equal:first_due_on'],
            /** Verilirse kredi parası bu hesaba girer; `account_id` ile aynı para biriminde olmalı. */
            'deposit_account_id' => ['nullable', 'integer', $this->ownActiveAccount()],
            /** Günü geçmiş taksitler de hesaptan düşülsün mü? Verilmezse ödenmiş sayılır, hesaba dokunulmaz. */
            'post_past' => ['nullable', 'boolean'],
            /** Bu kredinin yerine geçtiği, net varlıkta elle izlenen açık borç kalemi; kapatılır. */
            'replaces_id' => ['nullable', 'integer', Rule::exists(NetWorthItem::class, 'id')->where('user_id', $this->user()->id)->whereNull('closed_on')
                ->whereIn('kind', [ItemKind::Loan->value, ItemKind::OtherDebt->value])],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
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
            'name' => (string) $data['name'],
            'account_id' => (int) $data['account_id'],
            'category_id' => $categoryId,
            'currency' => (string) Account::whereKey((int) $data['account_id'])->value('currency'),
            'principal_minor' => Money::parseMinor((string) $data['amount']),
            'installment_minor' => Money::parseMinor((string) $data['installment']),
            'installment_count' => $count,
            'paid_count' => $paid,
            'opened_on' => (string) ($data['opened_on'] ?? min($today, $first->subMonthNoOverflow()->toDateString())),
            'first_due_on' => (string) $data['first_due_on'],
        ];
    }

    /** Seçilen kategori; seçilmediyse faiz için ortak kategori. */
    public function categoryId(CategoryService $categories): int
    {
        return $this->optionalId('category_id')
            ?? Category::where('user_id', $this->user()->id)->where('name', __('debts.loan.interestCategory'))->value('id')
            ?? $categories->createCategory(['name' => __('debts.loan.interestCategory')])->id;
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
    protected function payingAccount(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            $account = Account::where('user_id', $this->user()->id)->whereKey((int) $value)->first();
            if ($account === null || $account->isCreditCard() || ($account->isArchived() && (int) $this->loan()?->account_id !== $account->id)) {
                $fail(__('debts.error.payingAccount'));
            }
        };
    }

    protected function usableCategory(): Exists
    {
        return Rule::exists('categories', 'id')->where(fn ($q) => $q->where('user_id', $this->user()->id)->orWhere('is_default', true));
    }

    private function loan(): ?Loan
    {
        $id = $this->route('loan');

        return $id === null ? null : Loan::where('user_id', $this->user()->id)->whereKey((int) $id)->first();
    }
}
