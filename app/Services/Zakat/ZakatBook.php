<?php

namespace App\Services\Zakat;

use App\Actions\Transactions\CreateTransaction;
use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\DeletionReason;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Domain\Zakat\ZakatRules;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Services\CategoryService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Zekât yılı, kesinleşen yıllar ve verilenler (ADR 0102, 0103). */
final class ZakatBook
{
    public function __construct(
        private ZakatStatement $statement,
        private CreateTransaction $create,
        private DeleteTransaction $deleteTransaction,
        private CategoryService $categories,
    ) {}

    /** Sıradaki zekât günü; başlangıç yazılmadıysa null. */
    public static function dueOn(int $userId): ?CarbonImmutable
    {
        $started = ZakatSetting::find($userId)?->started_on;
        if ($started === null) {
            return null;
        }
        $last = ZakatYear::where('user_id', $userId)->max('due_on');

        return ZakatRules::next($started, $last === null ? null : CarbonImmutable::parse((string) $last));
    }

    /** Kesinleşen zekâttan kalan; eksi ise önceden verilen. */
    public function remaining(int $userId): int
    {
        return (int) ZakatYear::where('user_id', $userId)->sum('amount_minor')
            - (int) ZakatPayment::where('user_id', $userId)->where('kind', ZakatPayment::ZAKAT)->sum('amount_minor');
    }

    /**
     * Verileni yazar; hesap seçildiyse aynı tutar o hesaptan gider de olur (ADR 0103).
     *
     * @param  array{kind: string, paid_on: string, amount_minor: int, note: string|null}  $data
     */
    public function pay(int $userId, array $data, ?int $accountId): void
    {
        DB::transaction(function () use ($userId, $data, $accountId) {
            $payment = ZakatPayment::create(['user_id' => $userId, ...$data]);
            if ($accountId !== null) {
                $this->create->handle($userId, [
                    'account_id' => $accountId, 'category_id' => $this->categories->zakat($userId)->id, 'type' => 'expense',
                    'amount' => Money::ofMinor($data['amount_minor'], Currency::TRY)->toDecimal(), 'date' => $data['paid_on'],
                    'description' => __('zakat.kinds.'.$data['kind']), 'zakat_payment_id' => $payment->id,
                ]);
            }
        });
    }

    /** Kaydı ve varsa hesaptaki giderini siler. */
    public function forget(ZakatPayment $payment): void
    {
        DB::transaction(function () use ($payment) {
            if ($payment->expense !== null) {
                $this->deleteTransaction->handle($payment->expense, DeletionReason::Zakat);
            }
            $payment->delete();
        });
    }

    /** @param  list<string>  $counted  İşaretli kalemler. */
    public function save(int $userId, ?string $startedOn, array $counted, CarbonImmutable $today): void
    {
        $choices = [];
        foreach ($this->statement->for($userId, $today)['lines'] as $line) {
            $checked = in_array($line->key, $counted, true);
            if ($checked !== $line->default) {
                $choices[$line->key] = $checked;
            }
        }
        ZakatSetting::updateOrCreate(['user_id' => $userId], ['started_on' => $startedOn, 'choices' => $choices]);
    }

    /** Günü gelen yılı bugünkü hesapla kesinleştirir. Günü gelmediyse ya da nisaba ulaşılmadıysa false. */
    public function record(int $userId, CarbonImmutable $today): bool
    {
        return DB::transaction(function () use ($userId, $today) {
            ZakatSetting::whereKey($userId)->lockForUpdate()->first();
            $due = self::dueOn($userId);
            $now = $this->statement->for($userId, $today);
            if ($due === null || $due->gt($today) || ! $now['due'] || $now['missing']) {
                return false;
            }
            ZakatYear::create(['user_id' => $userId, 'due_on' => $due->toDateString(), 'recorded_on' => $today->toDateString(), 'nisab_minor' => $now['nisab'], 'assets_minor' => $now['assets'], 'debts_minor' => $now['debts'], 'amount_minor' => $now['amount']]);

            return true;
        });
    }
}
