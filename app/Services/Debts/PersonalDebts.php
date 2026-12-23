<?php

namespace App\Services\Debts;

use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Kişilerle borç ve alacak (ADR 0043). Borç ile hesaptaki transferi hep
 * birlikte değişir; transferin açıklaması kişi adı taşımaz. Kilit sırası: hesaplar, kullanıcı ya da borç.
 */
final class PersonalDebts
{
    private const ATTEMPTS = 3;

    public function __construct(private DebtCash $cash, private AuditLogger $audit) {}

    /**
     * Bitmemiş borç ve alacakların kalanı. Para birimleri toplanmaz; her birim kendi satırında.
     *
     * @param  iterable<PersonalDebt>  $debts  Ödemeleri yüklü.
     * @return array<string, array{borrowed: int, lent: int}>
     */
    public static function totals(iterable $debts): array
    {
        $totals = [];
        foreach ($debts as $debt) {
            $left = $debt->remaining();
            if ($left > 0) {
                $totals[(string) $debt->currency] ??= ['borrowed' => 0, 'lent' => 0];
                $totals[(string) $debt->currency][$debt->direction] += $left;
            }
        }

        return $totals;
    }

    /** @param  array{person: string, direction: 'lent'|'borrowed', amount_minor: int, currency: string, opened_on: string, due_on: string|null, note: string|null}  $data */
    public function create(int $userId, array $data, ?int $accountId): PersonalDebt
    {
        return DB::transaction(function () use ($userId, $data, $accountId) {
            $accounts = $this->cash->lock($userId, [$accountId]);
            User::whereKey($userId)->lockForUpdate()->firstOrFail();
            if (PersonalDebt::where('user_id', $userId)->count() >= PersonalDebt::MAX_PER_USER) {
                throw ValidationException::withMessages(['form' => __('debts.error.limit', ['max' => PersonalDebt::MAX_PER_USER])]);
            }

            $debt = new PersonalDebt([...$data, 'user_id' => $userId]);
            if ($accountId !== null) {
                $debt->transfer_id = $this->cash->open(
                    $this->cash->account($accounts, $accountId, $data['currency']),
                    $debt->isLent() ? -$debt->amount_minor : $debt->amount_minor,
                    $data['opened_on'], __('debts.transfer.'.$debt->direction),
                );
            }
            $debt->save();
            $this->audit->created('personal_debt', $debt);

            return $debt;
        }, self::ATTEMPTS);
    }

    /** @param  array{person: string, due_on: string|null, note: string|null}  $data */
    public function update(PersonalDebt $debt, array $data): void
    {
        DB::transaction(function () use ($debt, $data) {
            $locked = PersonalDebt::whereKey($debt->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);
            $locked->update($data);
            $this->audit->updated('personal_debt', $locked, $before);
        }, self::ATTEMPTS);
    }

    public function pay(PersonalDebt $debt, int $minor, string $day, ?int $accountId): PersonalDebtPayment
    {
        return DB::transaction(function () use ($debt, $minor, $day, $accountId) {
            $accounts = $this->cash->lock((int) $debt->user_id, [$accountId]);
            $locked = PersonalDebt::whereKey($debt->id)->lockForUpdate()->firstOrFail();
            if ($minor > $locked->remaining()) {
                throw ValidationException::withMessages(['amount' => __('debts.error.tooMuch')]);
            }
            if ($locked->payments->count() >= PersonalDebt::MAX_PAYMENTS) {
                throw ValidationException::withMessages(['form' => __('debts.error.payments', ['max' => PersonalDebt::MAX_PAYMENTS])]);
            }

            $payment = new PersonalDebtPayment(['personal_debt_id' => $locked->id, 'amount_minor' => $minor, 'paid_on' => $day]);
            if ($accountId !== null) {
                $payment->transfer_id = $this->cash->open(
                    $this->cash->account($accounts, $accountId, (string) $locked->currency),
                    $locked->isLent() ? $minor : -$minor,
                    $day, __('debts.transfer.'.$locked->direction.'Back'),
                );
            }
            $payment->save();
            $this->audit->created('debt_payment', $payment, (int) $locked->user_id);

            return $payment;
        }, self::ATTEMPTS);
    }

    public function deletePayment(PersonalDebt $debt, PersonalDebtPayment $payment): void
    {
        DB::transaction(function () use ($debt, $payment) {
            $accounts = $this->cash->lock((int) $debt->user_id, [], [$payment->transfer_id]);
            PersonalDebt::whereKey($debt->id)->lockForUpdate()->firstOrFail();
            $locked = PersonalDebtPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            $before = $this->audit->snapshot($locked);
            $locked->delete();
            $this->cash->close([$locked->transfer_id], $accounts);
            $this->audit->deleted('debt_payment', $locked, $before, (int) $debt->user_id);
        }, self::ATTEMPTS);
    }

    /** Borcu, ödemelerini ve hepsinin hesap hareketlerini siler. */
    public function delete(PersonalDebt $debt): void
    {
        DB::transaction(function () use ($debt) {
            // Hesaplar borçtan önce kilitlenir; araya giren ödemenin hesabı kilitsiz kalırsa close() reddeder.
            $accounts = $this->cash->lock((int) $debt->user_id, [], [
                $debt->transfer_id, ...PersonalDebtPayment::where('personal_debt_id', $debt->id)->pluck('transfer_id')->values()->all(),
            ]);
            $locked = PersonalDebt::whereKey($debt->id)->lockForUpdate()->firstOrFail();
            // İlk okuma görüntüyü sabitledi; araya giren ödeme ancak kilitli okumada görünür.
            $locked->setRelation('payments', $locked->payments()->lockForUpdate()->get());
            $transfers = [$locked->transfer_id, ...$locked->payments->pluck('transfer_id')->values()->all()];
            $before = [...$this->audit->snapshot($locked), 'payments' => $locked->payments->map(fn (PersonalDebtPayment $p) => [
                'amount_minor' => $p->amount_minor, 'paid_on' => $p->paid_on->toDateString(),
            ])->all()];
            $locked->payments()->delete();
            $locked->delete();
            $this->cash->close($transfers, $accounts);
            $this->audit->deleted('personal_debt', $locked, $before);
        }, self::ATTEMPTS);
    }
}
