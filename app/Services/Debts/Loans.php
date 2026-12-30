<?php

namespace App\Services\Debts;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\DeletionReason;
use App\Domain\Debt\LoanSchedule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\Category;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\NetWorthItem;
use App\Models\RecurringRule;
use App\Models\Transaction;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\NetWorth\NetWorthItems;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/**
 * Krediler (ADR 0043). Taksit günü gelince anapara payı hesaptan karşı ucu boş
 * transferle, faiz payı gider olarak çıkar. Kilit sırası: hesaplar, kullanıcı
 * ya da kredi; (kredi, taksit no) çifti tekildir.
 */
final class Loans
{
    use Localizable;

    public const SHORTER = 'shorter';

    public const LIGHTER = 'lighter';

    public const ATTEMPTS = 3;

    public function __construct(
        private DebtCash $cash,
        private CreateTransaction $createTransaction,
        private DeleteTransaction $deleteTransaction,
        private NetWorthItems $netWorth,
        private AuditLogger $audit,
    ) {}

    /** Taksitle aynı tutarda süren düzenli gider: aynı taksit elle de yazıldıysa iki kez sayılır. Kapalı kredide null. */
    public static function duplicateRule(Loan $loan): ?RecurringRule
    {
        return ! $loan->isOpen() ? null : RecurringRule::where('user_id', $loan->user_id)->where('type', 'expense')
            ->whereNull('paused_at')->whereNotNull('next_run_on')
            ->where('currency', $loan->currency)->where('amount_minor', $loan->installment_minor)->first();
    }

    /**
     * Açık kredilerin kalan anaparası, aylık taksidi ve ödenecek faizi. Para
     * birimleri toplanmaz; her birim kendi satırında.
     *
     * @param  iterable<Loan>  $loans
     * @return array<string, array{loans: int, monthly: int, interest: int}>
     */
    public static function totals(iterable $loans): array
    {
        $totals = [];
        foreach ($loans as $loan) {
            if ($loan->isOpen()) {
                $sum = &$totals[(string) $loan->currency];
                $sum ??= ['loans' => 0, 'monthly' => 0, 'interest' => 0];
                $sum['loans'] += $loan->remaining();
                $sum['monthly'] += $loan->installment_minor;
                $sum['interest'] += $loan->schedule()->interestAfter($loan->paid_count);
                unset($sum);
            }
        }

        return $totals;
    }

    /**
     * $data['paid_count']: kredi eklenmeden önce ödenmiş taksitler. Hesaba
     * yazılmazlar, yalnızca kalan borcu ve geçmişi belirlerler.
     *
     * @param  array{account_id: int, category_id: int, name: string, currency: string, principal_minor: int, installment_minor: int, installment_count: int, paid_count: int, opened_on: string, first_due_on: string}  $data
     * @param  int|null  $depositId  Kredi parasının girdiği hesap.
     * @param  int|null  $replacesId  Yerine geçtiği, net varlıkta elle izlenen borç.
     */
    public function create(int $userId, array $data, ?int $depositId, ?int $replacesId, ?CarbonImmutable $today = null): Loan
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();

        return DB::transaction(function () use ($userId, $data, $depositId, $replacesId, $today) {
            $accounts = $this->cash->lock($userId, [$data['account_id'], $depositId]);
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            $this->cash->account($accounts, $data['account_id'], $data['currency']);
            $this->ensureCategory($userId, $data['category_id']);
            if (Loan::where('user_id', $userId)->count() >= Loan::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('debts.error.limit', ['max' => Loan::MAX_PER_USER])]);
            }

            $loan = new Loan([
                ...$data, 'user_id' => $userId, 'paid_earlier' => 0,
                'plan_principal_minor' => $data['principal_minor'], 'last_installment_minor' => $data['installment_minor'],
            ]);
            if ($replacesId !== null) {
                $item = NetWorthItem::where('user_id', $userId)->whereKey($replacesId)->whereNull('closed_on')->lockForUpdate()->first();
                if ($item === null || ! $item->kind->isDebt()) {
                    throw ValidationException::withMessages(['replaces_id' => __('debts.error.replaces')]);
                }
                $this->netWorth->update($item, ['name' => $item->name, 'closed_on' => $today->toDateString()]);
                $loan->counted_from = $today;
            }
            if ($depositId !== null) {
                $loan->transfer_id = $this->cash->open(
                    $this->cash->account($accounts, $depositId, $data['currency'], 'deposit_account_id'),
                    $loan->principal_minor, $data['opened_on'], __('debts.transfer.loan', ['name' => $loan->name]),
                );
            }
            $loan->save();
            $this->audit->created('loan', $loan);

            $rows = [];
            $schedule = $loan->schedule();
            for ($n = 1; $n <= $loan->paid_count; $n++) {
                $part = $schedule->payment($n);
                $rows[] = [
                    'loan_id' => $loan->id, 'number' => $n, 'paid_on' => $loan->dueOn($n)->toDateString(),
                    'principal_minor' => $part['principal'], 'interest_minor' => $part['interest'], 'created_at' => now(), 'updated_at' => now(),
                ];
            }
            LoanPayment::insert($rows);
            if ($loan->paid_count === $loan->installment_count) {
                $loan->update(['closed_on' => $loan->dueOn($loan->installment_count)]);
            }
            $this->postLocked($loan, $accounts, $today);

            return $loan;
        }, self::ATTEMPTS);
    }

    /**
     * Vadesi gelen taksitleri yazar; kaçan günler de sırayla yazılır.
     *
     * @return int Yazılan taksit.
     */
    public function postDue(Loan $loan, ?CarbonImmutable $today = null): int
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $locale = User::whereKey($loan->user_id)->value('locale');

        // Zamanlanmış görevde istek dili yoktur; açıklama kullanıcının dilinde yazılır.
        return $this->withLocale($locale, fn () => DB::transaction(function () use ($loan, $today) {
            [$locked, $accounts] = $this->lockLoan($loan);
            // Hesap arşivdeyse kredi bekler; hesap geri açılınca devam eder.
            $account = $accounts[$locked->account_id] ?? null;

            return $account === null || $account->isArchived() ? 0 : $this->postLocked($locked, $accounts, $today);
        }, self::ATTEMPTS));
    }

    /** @param  array{name: string, account_id: int, category_id: int}  $data  Sonraki taksitler için geçerlidir. */
    public function update(Loan $loan, array $data): void
    {
        DB::transaction(function () use ($loan, $data) {
            [$locked, $accounts] = $this->lockLoan($loan, $data['account_id']);
            if ($data['account_id'] !== $locked->account_id) {
                $this->cash->account($accounts, $data['account_id'], (string) $locked->currency);
            }
            $this->ensureCategory((int) $locked->user_id, $data['category_id']);
            $before = $this->audit->snapshot($locked);
            $locked->update($data);
            $this->audit->updated('loan', $locked, $before);
        }, self::ATTEMPTS);
    }

    /**
     * Ara ödeme: tutarın tamamı anaparadan düşer, kalan borç aynı oranla
     * yeniden planlanır (süre kısalır ya da taksit düşer).
     *
     * @param  self::SHORTER|self::LIGHTER  $mode
     */
    public function payExtra(Loan $loan, int $minor, string $day, string $mode, ?CarbonImmutable $today = null): void
    {
        $this->change($loan, 'loan.extra_payment', $day, $today, function (Loan $locked, Account $account) use ($minor, $day, $mode) {
            $left = $locked->remaining() - $minor;
            if ($left <= 0) {
                throw ValidationException::withMessages(['amount' => __('debts.error.closeInstead')]);
            }
            $old = $locked->schedule();
            try {
                $plan = $mode === self::LIGHTER
                    ? LoanSchedule::lighter($left, $old->rate, $locked->installment_count - $locked->paid_count)
                    : LoanSchedule::shorter($left, $old->rate, $old->installment);
            } catch (InvalidArgumentException) {
                throw ValidationException::withMessages(['amount' => __('debts.error.plan')]);
            }
            $locked->fill([
                'plan_principal_minor' => $plan->principal, 'installment_minor' => $plan->installment, 'last_installment_minor' => $plan->last,
                'installment_count' => $plan->count, 'paid_earlier' => $locked->paid_earlier + $locked->paid_count, 'paid_count' => 0,
            ]);

            return $this->record($locked, $account, null, $day, $minor, 0, __('debts.transfer.extra', ['name' => $locked->name]));
        });
    }

    /** Erken kapama: bankaya ödenen toplam; kalan anaparayı aşan kısmı faizdir. */
    public function close(Loan $loan, int $minor, string $day, ?CarbonImmutable $today = null): void
    {
        $this->change($loan, 'loan.closed', $day, $today, function (Loan $locked, Account $account) use ($minor, $day) {
            $left = $locked->remaining();
            if ($minor < $left) {
                throw ValidationException::withMessages(['amount' => __('debts.error.closeLess')]);
            }
            $locked->closed_on = CarbonImmutable::parse($day);

            return $this->record($locked, $account, null, $day, $left, $minor - $left, __('debts.transfer.close', ['name' => $locked->name]));
        });
    }

    /** Son kayıt ara ödeme ya da erken kapamaysa geri alır; plan eski hâline döner. */
    public function undo(Loan $loan): void
    {
        DB::transaction(function () use ($loan) {
            [$locked, $accounts] = $this->lockLoan($loan, null, $this->transferIds($loan));
            $last = LoanPayment::where('loan_id', $locked->id)->orderByDesc('id')->lockForUpdate()->first();
            if ($last === null || $last->plan_before === null) {
                throw ValidationException::withMessages(['form' => __('debts.error.undo')]);
            }
            $before = $this->audit->snapshot($locked);
            $this->remove([$last], $accounts);
            $locked->fill(Arr::only($last->plan_before, Loan::PLAN_FIELDS));
            $locked->save();
            $this->audit->updated('loan', $locked, $before, 'loan.undone');
        }, self::ATTEMPTS);
    }

    /** Krediyi, ödemelerini ve hepsinin hesap hareketlerini siler. */
    public function delete(Loan $loan): void
    {
        DB::transaction(function () use ($loan) {
            [$locked, $accounts] = $this->lockLoan($loan, null, [$loan->transfer_id, ...$this->transferIds($loan)]);
            $before = $this->audit->snapshot($locked);
            $this->remove(array_values($locked->payments()->lockForUpdate()->get()->all()), $accounts);
            $transfer = $locked->transfer_id;
            $locked->delete();
            $this->cash->close([$transfer], $accounts);
            $this->audit->deleted('loan', $locked, $before);
        }, self::ATTEMPTS);
    }

    /** @param  callable(Loan, Account): LoanPayment  $apply */
    private function change(Loan $loan, string $action, string $day, ?CarbonImmutable $today, callable $apply): void
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        DB::transaction(function () use ($loan, $action, $day, $today, $apply) {
            [$locked, $accounts] = $this->lockLoan($loan);
            $account = $this->cash->account($accounts, $locked->account_id, (string) $locked->currency, 'form');
            $this->postLocked($locked, $accounts, $today);
            if (! $locked->isOpen()) {
                throw ValidationException::withMessages(['form' => __('debts.error.closed')]);
            }
            // Plan geçmişe dönük değişmez: yazılmış taksitlerin payları sabittir.
            $latest = max($locked->opened_on->toDateString(), substr((string) LoanPayment::where('loan_id', $locked->id)->lockForUpdate()->max('paid_on'), 0, 10));
            if ($day < $latest) {
                throw ValidationException::withMessages(['paid_on' => __('debts.error.tooEarly', [
                    'date' => CarbonImmutable::parse($latest)->locale(app()->getLocale())->translatedFormat('j F Y'),
                ])]);
            }

            $before = $this->audit->snapshot($locked);
            $plan = Arr::only($locked->attributesToArray(), Loan::PLAN_FIELDS);
            $apply($locked, $account)->update(['plan_before' => $plan]);
            $locked->save();
            $this->audit->updated('loan', $locked, $before, $action);
        }, self::ATTEMPTS);
    }

    /** @param  array<int, Account>  $accounts */
    private function postLocked(Loan $loan, array $accounts, CarbonImmutable $today): int
    {
        $posted = 0;
        while ($loan->isOpen() && $loan->paid_count < $loan->installment_count && $loan->dueOn($loan->paid_count + 1)->lessThanOrEqualTo($today)) {
            $n = $loan->paid_count + 1;
            $part = $loan->schedule()->payment($n);
            $number = $loan->paid_earlier + $n;
            $day = $loan->dueOn($n);
            $this->record($loan, $accounts[$loan->account_id], $number, $day->toDateString(), $part['principal'], $part['interest'], $loan->label($number));
            $loan->paid_count = $n;
            if ($n === $loan->installment_count) {
                $loan->closed_on = $day;
            }
            $posted++;
        }
        if ($posted > 0) {
            $loan->save(); // Sıradaki gün yeniden hesaplanır.
        }

        return $posted;
    }

    private function record(Loan $loan, Account $account, ?int $number, string $day, int $principal, int $interest, string $title): LoanPayment
    {
        $transaction = $interest === 0 ? null : $this->createTransaction->handle((int) $loan->user_id, [
            'account_id' => $account->id,
            'category_id' => $loan->category_id,
            'type' => 'expense',
            'amount' => Money::ofMinor($interest, Currency::from((string) $loan->currency))->toDecimal(),
            'date' => $day,
            'description' => __('debts.transfer.interest', ['title' => $title]),
            'loan_id' => $loan->id,
        ]);

        return LoanPayment::create([
            'loan_id' => $loan->id, 'number' => $number, 'paid_on' => $day, 'principal_minor' => $principal, 'interest_minor' => $interest,
            'transfer_id' => $this->cash->open($account, -$principal, $day, $title), 'transaction_id' => $transaction?->id,
        ]);
    }

    /**
     * @param  list<LoanPayment>  $payments
     * @param  array<int, Account>  $accounts
     */
    private function remove(array $payments, array $accounts): void
    {
        LoanPayment::whereIn('id', array_map(fn (LoanPayment $p) => $p->id, $payments))->delete();
        $this->cash->close(array_map(fn (LoanPayment $p) => $p->transfer_id, $payments), $accounts);
        $transactions = array_values(array_filter(array_map(fn (LoanPayment $p) => $p->transaction_id, $payments)));
        foreach (Transaction::whereIn('id', $transactions)->get() as $transaction) {
            $this->deleteTransaction->handle($transaction, DeletionReason::Loan);
        }
    }

    /** @return list<int|null> */
    private function transferIds(Loan $loan): array
    {
        return array_values(LoanPayment::where('loan_id', $loan->id)->pluck('transfer_id')->all());
    }

    /**
     * Hesaplar krediden önce kilitlendiği için bağ kilitsiz okunur, kilit altında
     * doğrulanır. Bu okuma görüntüyü sabitler; ödemeler sonra kilitli okunmalıdır.
     *
     * @param  list<int|null>  $transferIds
     * @return array{0: Loan, 1: array<int, Account>}
     */
    private function lockLoan(Loan $loan, ?int $accountId = null, array $transferIds = []): array
    {
        $linked = (int) Loan::whereKey($loan->id)->firstOrFail()->account_id;
        $accounts = $this->cash->lock((int) $loan->user_id, [$linked, $accountId], $transferIds);
        $locked = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
        if ((int) $locked->account_id !== $linked) {
            throw ValidationException::withMessages(['form' => __('debts.error.changed')]);
        }

        return [$locked, $accounts];
    }

    private function ensureCategory(int $userId, int $categoryId): void
    {
        if (! Category::whereKey($categoryId)->where(fn ($q) => $q->where('user_id', $userId)->orWhere('is_default', true))->exists()) {
            throw ValidationException::withMessages(['category_id' => __('debts.error.category')]);
        }
    }
}
