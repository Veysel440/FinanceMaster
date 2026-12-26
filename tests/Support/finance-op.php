<?php

/**
 * Eşzamanlılık testlerinin ayrı PHP süreci (RacesProcesses).
 * Laravel'i test ortamıyla (çağıranın ortam değişkenleri) başlatır, tek bir
 * finansal işlemi yürütür ve sonucu JSON olarak yazar. Her süreç kendi
 * veritabanı bağlantısını açar; böylece kilitler gerçekten ayrı
 * bağlantılar arasında yarışır.
 *
 * Kullanım: php finance-op.php <işlem> '<json argümanlar>'
 */

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Goals\ReverseGoalAutosave;
use App\Actions\Import\ImportTransactions;
use App\Actions\Installments\PostDueInstallments;
use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Actions\Sms\CommitSms;
use App\Actions\Transactions\ReversalReason;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transfers\DeleteTransfer;
use App\Domain\Market\MarketSymbol;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Exceptions\DomainConflict;
use App\Models\Account;
use App\Models\Goal;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\PersonalDebt;
use App\Models\PortfolioTrade;
use App\Models\Stock;
use App\Models\Transaction;
use App\Models\Transfer;
use App\Services\AccountService;
use App\Services\Debts\Loans;
use App\Services\Debts\PersonalDebts;
use App\Services\Goals\GoalAutosaver;
use App\Services\GoalService;
use App\Services\Portfolio\PortfolioTrades;
use App\Services\Stocks\StockTrades;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

// Yalnızca test veritabanında çalışır: çağıran beklenen adı verir; yanlış
// ortamda (ör. .env'deki geliştirme veritabanı) hiçbir şey yazılmaz.
$expected = getenv('FM_TEST_DATABASE');
$actual = DB::connection()->getDatabaseName();
if (app()->environment() !== 'testing' || ! is_string($expected) || ! str_ends_with($expected, '_test') || $actual !== $expected) {
    fwrite(STDERR, "finance-op: test veritabanı değil ({$actual}); çalıştırılmadı.\n");
    exit(2);
}

[$op, $args] = [$argv[1] ?? '', json_decode($argv[2] ?? '{}', true, flags: JSON_THROW_ON_ERROR)];
if (isset($args['now'])) {
    Carbon::setTestNow($args['now']);
    CarbonImmutable::setTestNow($args['now']);
}

// Hedef satırını kilitleyen sorgular: işlemin kaç kez denendiğini gösterir.
$goalLocks = 0;
DB::listen(function (QueryExecuted $q) use (&$goalLocks) {
    if (str_starts_with($q->sql, 'select * from `goals`') && str_ends_with($q->sql, 'for update')) {
        $goalLocks++;
    }
});

$out = ['ok' => true];
try {
    $out['result'] = match ($op) {
        'reverse' => app(ReverseGoalAutosave::class)->handle(Goal::findOrFail($args['goal']), $args['run'])->id,
        'autosave' => app(GoalAutosaver::class)->run(
            $args['plan'], $args['user'], CarbonImmutable::parse($args['now'])->startOfDay(),
        )?->status,
        'contribute' => app(RecordGoalContribution::class)->add(Goal::findOrFail($args['goal']), [
            'amount' => $args['amount'], 'date' => $args['date'],
        ])->id,
        'archive-account' => app(AccountService::class)->remove(Account::findOrFail($args['account'])),
        'import' => app(ImportTransactions::class)->handle($args['user'], $args['account'], $args['rows'], null, $args['as_of']),
        'recurring-create' => app(SaveRecurringRule::class)->create($args['user'], $args['data'])->id,
        'recurring-pay' => app(SettleOccurrence::class)->pay($args['user'], $args['rule'], $args['due'], $args['amount'], $args['due'])->id,
        'archive-goal' => app(GoalService::class)->removeGoal(Goal::findOrFail($args['goal'])),
        'reverse-transaction' => app(ReverseTransaction::class)->handle(
            Transaction::findOrFail($args['transaction']), Money::ofMinor($args['minor'], Currency::TRY), CarbonImmutable::parse($args['day']), ReversalReason::BankCancellation,
        )->id,
        'sms' => app(CommitSms::class)->handle($args['user'], $args['items'], CarbonImmutable::parse($args['now'])->startOfDay(), $args['as_of'] ?? null),
        'installment-post' => app(PostDueInstallments::class)->handle(InstallmentPlan::findOrFail($args['plan']), CarbonImmutable::parse($args['day'])),
        'delete-transfer' => (function () use ($args) {
            app(DeleteTransfer::class)->handle(Transfer::findOrFail($args['transfer']));

            return 'deleted';
        })(),
        'portfolio-sell' => app(PortfolioTrades::class)->create($args['user'], [
            'symbol' => MarketSymbol::Gold, 'side' => 'sell', 'traded_on' => $args['day'],
            'quantity' => $args['quantity'], 'price' => $args['price'], 'fee_minor' => 0, 'note' => null,
        ], $args['account'])->id,
        'portfolio-delete' => (function () use ($args) {
            app(PortfolioTrades::class)->delete(PortfolioTrade::findOrFail($args['trade']));

            return 'deleted';
        })(),
        'stock-sell' => app(StockTrades::class)->create($args['user'], Stock::findOrFail($args['stock']), [
            'side' => $args['side'] ?? 'sell', 'traded_on' => $args['day'], 'quantity' => $args['quantity'], 'price' => $args['price'], 'cost_minor' => null, 'fee_minor' => 0, 'note' => null,
        ], $args['account'])->id,
        'stock-price' => (function () use ($args) {
            app(StockTrades::class)->savePrices($args['user'], $args['day'], $args['prices']);

            return 'saved';
        })(),
        'loan-post' => app(Loans::class)->postDue(Loan::findOrFail($args['loan']), CarbonImmutable::parse($args['day'])),
        'loan-close' => (function () use ($args) {
            app(Loans::class)->close(Loan::findOrFail($args['loan']), $args['minor'], $args['day'], CarbonImmutable::parse($args['day']));

            return 'closed';
        })(),
        'loan-undo' => (function () use ($args) {
            app(Loans::class)->undo(Loan::findOrFail($args['loan']));

            return 'undone';
        })(),
        'loan-delete' => (function () use ($args) {
            app(Loans::class)->delete(Loan::findOrFail($args['loan']));

            return 'deleted';
        })(),
        'debt-delete' => (function () use ($args) {
            app(PersonalDebts::class)->delete(PersonalDebt::findOrFail($args['debt']));

            return 'deleted';
        })(),
        'debt-pay' => app(PersonalDebts::class)->pay(PersonalDebt::findOrFail($args['debt']), $args['minor'], $args['day'], $args['account'])->id,
        default => throw new InvalidArgumentException("Bilinmeyen işlem: {$op}"),
    };
} catch (DomainConflict $e) {
    $out = ['ok' => false, 'code' => $e->errorCode];
} catch (ValidationException $e) {
    $out = ['ok' => false, 'code' => array_key_first($e->errors())];
} catch (ModelNotFoundException) {
    $out = ['ok' => false, 'code' => 'not_found'];
}
$out['goal_locks'] = $goalLocks;

echo json_encode($out);
