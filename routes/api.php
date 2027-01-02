<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\AuditLog\AuditLogController;
use App\Http\Controllers\Api\Auth\ApiAuthController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\TwoFactorController;
use App\Http\Controllers\Api\Budget\BudgetController;
use App\Http\Controllers\Api\Budget\BudgetRuleController;
use App\Http\Controllers\Api\Card\CardController;
use App\Http\Controllers\Api\Card\CardPayoffController;
use App\Http\Controllers\Api\Card\InstallmentTrialController;
use App\Http\Controllers\Api\Card\TrackedPayoffController;
use App\Http\Controllers\Api\Category\CategoryController;
use App\Http\Controllers\Api\Circle\SavingsCircleController;
use App\Http\Controllers\Api\Debt\LoanController;
use App\Http\Controllers\Api\Debt\PersonalDebtController;
use App\Http\Controllers\Api\Deposit\TermDepositController;
use App\Http\Controllers\Api\Expense\ExpenseClassificationController;
use App\Http\Controllers\Api\Goal\GoalController;
use App\Http\Controllers\Api\Health\FinancialHealthController;
use App\Http\Controllers\Api\Import\ImportController;
use App\Http\Controllers\Api\Import\ImportTemplateController;
use App\Http\Controllers\Api\Inflation\InflationController;
use App\Http\Controllers\Api\Insight\InsightController;
use App\Http\Controllers\Api\Market\MarketRateController;
use App\Http\Controllers\Api\NetWorth\NetWorthController;
use App\Http\Controllers\Api\Notification\NotificationController;
use App\Http\Controllers\Api\Planning\EmergencyFundController;
use App\Http\Controllers\Api\Planning\PlanningController;
use App\Http\Controllers\Api\Planning\SpendingPlanController;
use App\Http\Controllers\Api\Portfolio\PortfolioController;
use App\Http\Controllers\Api\Project\ProjectController;
use App\Http\Controllers\Api\Reconciliation\ReconciliationController;
use App\Http\Controllers\Api\Recurring\RecurringRuleController;
use App\Http\Controllers\Api\Recurring\SubscriptionController;
use App\Http\Controllers\Api\Rent\RentController;
use App\Http\Controllers\Api\Rent\RentTaxController;
use App\Http\Controllers\Api\Report\ReportController;
use App\Http\Controllers\Api\Report\YearReviewController;
use App\Http\Controllers\Api\Rule\TransactionRuleController;
use App\Http\Controllers\Api\Salary\SalaryController;
use App\Http\Controllers\Api\Scenario\ScenarioController;
use App\Http\Controllers\Api\Sms\SmsController;
use App\Http\Controllers\Api\Stock\StockController;
use App\Http\Controllers\Api\Stock\StockDayController;
use App\Http\Controllers\Api\Stock\StockToolController;
use App\Http\Controllers\Api\Stock\StockWatchController;
use App\Http\Controllers\Api\Transaction\TransactionController;
use App\Http\Controllers\Api\Transaction\TransactionExportController;
use App\Http\Controllers\Api\Transfer\TransferController;
use App\Http\Controllers\Api\User\AccountDataController;
use App\Http\Controllers\Api\User\PushDeviceController;
use App\Http\Controllers\Api\User\UserController;
use App\Http\Controllers\Api\Vehicle\VehicleController;
use App\Http\Controllers\Api\Warranty\WarrantyController;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Middleware\RestrictDemoAccount;
use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Route;

// Oturumsuz uçlarda hata iletilerinin dili isteğin `locale` alanıdır (tr/en); yoksa APP_LOCALE.
Route::post('login', [ApiAuthController::class, 'login'])
    ->middleware([SetUserLocale::class, 'throttle:login']);

// Girişin ikinci adımı (iki adımlı doğrulama açık hesaplar).
Route::post('two-factor-challenge', [ApiAuthController::class, 'twoFactorChallenge'])
    ->middleware([SetUserLocale::class, 'throttle:two-factor']);

// Şifremi unuttum: yanıt adresin kayıtlı olup olmadığını söylemez.
Route::post('forgot-password', [PasswordResetController::class, 'forgot'])
    ->middleware([SetUserLocale::class, 'throttle:forgot-password']);
Route::post('reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:reset-password');

// Kayıt numaraları yalnızca rakamdır: geçersiz bir adres denetleyiciye ulaşıp 500 değil, 404 döner.
Route::patterns(array_fill_keys(['transaction', 'account', 'transfer', 'recurring_rule', 'category', 'budget', 'goal', 'contribution'], '[0-9]{1,18}'));

Route::get('registration', [ApiAuthController::class, 'registrationStatus'])->middleware('throttle:30,1,registration-status');
Route::post('register', [ApiAuthController::class, 'register'])
    ->middleware([SetUserLocale::class, 'throttle:10,1,register']);

// Demo modu (config/demo.php): her ziyaretçiye geçici, yalıtılmış bir hesap.
Route::get('demo', [ApiAuthController::class, 'demoStatus'])->middleware('throttle:30,1,demo-status');
Route::post('demo', [ApiAuthController::class, 'startDemo'])->middleware('throttle:3,10,demo-start');

// E-postadaki bağlantı başka bir cihazda açılabilir: oturum gerekmez, belirteç tek kullanımlıktır.
Route::post('email-change/confirm', [UserController::class, 'confirmEmailChange'])
    ->middleware('throttle:6,1,email-change-confirm');

// Sayısal sınırların üçüncü parametresi (önek) zorunludur: önek olmadan
// Laravel sayacı yalnızca IP'ye ya da kullanıcıya bağlar ve bütün bu uçlar
// tek sayacı paylaşır (RateLimitIsolationTest).
Route::middleware(['auth:sanctum', SetUserLocale::class, 'throttle:api'])->group(function () {
    Route::post('logout', [ApiAuthController::class, 'logout']);

    // Para hareketi oluşturan istekler Idempotency-Key ile güvenle tekrarlanabilir.
    Route::middleware(EnsureIdempotency::class)->group(function () {
        Route::post('transactions', [TransactionController::class, 'store'])->name('api.transactions.store');
        Route::post('transactions/{id}/refunds', [TransactionController::class, 'refund'])->whereNumber('id')->name('api.transactions.refunds.store');
        Route::post('transfers', [TransferController::class, 'store'])->name('api.transfers.store');
        Route::post('accounts', [AccountController::class, 'store'])->name('api.accounts.store');
        Route::post('recurring-rules', [RecurringRuleController::class, 'store'])->name('api.recurring-rules.store');
        Route::post('recurring-rules/{id}/occurrences/{date}/pay', [RecurringRuleController::class, 'pay'])
            ->whereNumber('id')->where('date', '\d{4}-\d{2}-\d{2}')->name('api.recurring-rules.occurrences.pay');
        // Her istek 200 günlük kayıtları tarar: ayrı, dar bir sınır.
        Route::post('recurring-rules/suggestions/{key}/accept', [RecurringRuleController::class, 'accept'])
            ->where('key', '[0-9a-f]{16}')->middleware('throttle:20,1,recurring-suggestion-accept')->name('api.recurring-rules.suggestions.accept');
        Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:10,1,imports')->name('api.imports.store');
        Route::post('goals', [GoalController::class, 'store'])->name('api.goals.store');
        Route::post('goals/{goal}/contributions', [GoalController::class, 'addContribution'])->name('api.goals.contributions.store');
        Route::post('goals/{goal}/autosave/runs/{run}/reverse', [GoalController::class, 'reverseAutosaveRun'])
            ->whereNumber(['goal', 'run'])->name('api.goals.autosave.runs.reverse');
        Route::post('installment-plans', [CardController::class, 'store'])->name('api.installment-plans.store');
    });

    // SMS ile kayıt (ADR 0021). Kayıt toplu ve geri alınamaz: Idempotency-Key zorunlu.
    Route::post('sms/preview', [SmsController::class, 'preview'])->middleware('throttle:30,1,sms-preview');
    Route::post('sms/commit', [SmsController::class, 'commit'])
        ->middleware(['throttle:10,1,sms-commit', RequireIdempotencyKey::class, EnsureIdempotency::class])
        ->name('api.sms.commit');
    Route::get('sms-patterns', [SmsController::class, 'patterns']);
    Route::delete('sms-patterns/{id}', [SmsController::class, 'destroyPattern'])->whereNumber('id');

    // Kategori kuralları (ADR 0019).
    Route::get('transaction-rules', [TransactionRuleController::class, 'index']);
    Route::post('transaction-rules', [TransactionRuleController::class, 'store'])->middleware('throttle:30,1,rules-create');
    Route::get('transaction-rules/{id}', [TransactionRuleController::class, 'show'])->whereNumber('id');
    Route::put('transaction-rules/{id}', [TransactionRuleController::class, 'update'])->whereNumber('id')->middleware('throttle:30,1,rules-update');
    Route::delete('transaction-rules/{id}', [TransactionRuleController::class, 'destroy'])->whereNumber('id');
    Route::post('transaction-rules/{id}/apply', [TransactionRuleController::class, 'apply'])->whereNumber('id')->middleware('throttle:10,1,rules-apply');

    // Kredi kartları ve taksitler (ADR 0018).
    Route::get('cards', [CardController::class, 'overview']);
    Route::get('installment-plans', [CardController::class, 'index']);
    Route::get('installment-plans/{id}', [CardController::class, 'show'])->whereNumber('id');
    Route::post('installment-plans/{id}/close', [CardController::class, 'close'])->whereNumber('id');
    Route::post('installment-plans/{id}/cancel', [CardController::class, 'cancel'])->whereNumber('id');
    Route::delete('installment-plans/{id}', [CardController::class, 'destroy'])->whereNumber('id');

    // Dışa aktarma kaynak rotasından önce: aksi hâlde 'export' bir işlem kimliği sanılır.
    Route::get('transactions/export', TransactionExportController::class)->middleware('throttle:transactions-export')->name('api.transactions.export');
    Route::get('transactions/{id}/refund-incomes', [TransactionController::class, 'refundIncomes'])->whereNumber('id')->name('api.transactions.refund-incomes');
    Route::apiResource('transactions', TransactionController::class)->names('api.transactions')->except('store');
    Route::apiResource('accounts', AccountController::class)->names('api.accounts')->except('store');
    Route::post('accounts/{id}/restore', [AccountController::class, 'restore'])->whereNumber('id')->name('api.accounts.restore');
    Route::apiResource('transfers', TransferController::class)->names('api.transfers')->only(['index', 'destroy']);
    Route::get('subscriptions', [SubscriptionController::class, 'index'])->middleware('throttle:60,1,subscriptions');
    Route::get('subscriptions/summary', [SubscriptionController::class, 'summary'])->middleware('throttle:60,1,subscriptions-summary');
    Route::put('subscriptions/{recurring_rule}/details', [SubscriptionController::class, 'updateDetail'])->whereNumber('recurring_rule')->middleware('throttle:60,1,subscriptions-details');
    Route::post('subscriptions/{recurring_rule}/cancel', [SubscriptionController::class, 'cancel'])->whereNumber('recurring_rule')->middleware('throttle:30,1,subscriptions-cancel');
    Route::post('subscriptions/{recurring_rule}/restart', [SubscriptionController::class, 'restart'])->whereNumber('recurring_rule')->middleware('throttle:30,1,subscriptions-restart');
    Route::post('subscriptions/{recurring_rule}/link', [SubscriptionController::class, 'link'])->whereNumber('recurring_rule')->middleware('throttle:30,1,subscriptions-link');
    Route::get('year-review', YearReviewController::class)->middleware('throttle:60,1,year-review');
    Route::get('recurring-rules/pending', [RecurringRuleController::class, 'pending']);
    Route::post('recurring-rules/{id}/occurrences/{date}/skip', [RecurringRuleController::class, 'skip'])
        ->whereNumber('id')->where('date', '\d{4}-\d{2}-\d{2}');
    Route::get('recurring-rules/suggestions', [RecurringRuleController::class, 'suggestions']);
    Route::post('recurring-rules/suggestions/{key}/dismiss', [RecurringRuleController::class, 'dismiss'])
        ->where('key', '[0-9a-f]{16}')->middleware('throttle:20,1,recurring-suggestion-dismiss');
    Route::apiResource('recurring-rules', RecurringRuleController::class)->names('api.recurring-rules')->except('store');
    Route::get('audit-log', [AuditLogController::class, 'index']);
    Route::post('imports/preview', [ImportController::class, 'preview'])->middleware('throttle:30,1,imports-preview');
    // Öğrenilmiş ekstre şablonları (ADR 0020).
    Route::get('import-templates', [ImportTemplateController::class, 'index']);
    Route::delete('import-templates/{id}', [ImportTemplateController::class, 'destroy'])->whereNumber('id');
    Route::get('categories/suggest', [CategoryController::class, 'suggest']);
    Route::get('categories/usage', [CategoryController::class, 'usage']);
    Route::apiResource('categories', CategoryController::class)->names('api.categories');
    // Tekrarı güvenlidir: bütçesi olan kategori atlanır.
    Route::post('budgets/copy', [BudgetController::class, 'copy'])->middleware('throttle:20,1,budgets-copy');
    Route::apiResource('budgets', BudgetController::class)->names('api.budgets');
    Route::apiResource('goals', GoalController::class)->names('api.goals')->except('store');
    Route::get('goals/{goal}/contributions', [GoalController::class, 'contributions'])->name('api.goals.contributions.index');
    Route::delete('goals/{goal}/contributions/{contribution}', [GoalController::class, 'removeContribution'])->name('api.goals.contributions.destroy');
    Route::put('goals/{goal}/autosave', [GoalController::class, 'saveAutosave'])->name('api.goals.autosave.update');
    Route::delete('goals/{goal}/autosave', [GoalController::class, 'removeAutosave'])->name('api.goals.autosave.destroy');
    Route::get('goals/{goal}/autosave/runs', [GoalController::class, 'autosaveRuns'])->whereNumber('goal')->name('api.goals.autosave.runs.index');
    Route::post('goals/{goal}/restore', [GoalController::class, 'restore'])->whereNumber('goal')->name('api.goals.restore');

    // Kişisel enflasyon (ADR 0028).
    Route::get('inflation', [InflationController::class, 'show'])->middleware('throttle:30,1,inflation-show');
    Route::put('inflation/categories/{category}', [InflationController::class, 'updateCategory'])
        ->whereNumber('category')->middleware('throttle:60,1,inflation-category');

    // Borçlar, portföy, fiyatlar
    Route::middleware(EnsureIdempotency::class)->group(function () {
        Route::post('loans', [LoanController::class, 'store'])->middleware('throttle:20,1,loans-create')->name('api.loans.store');
        Route::post('loans/{loan}/extra-payments', [LoanController::class, 'payExtra'])->whereNumber('loan')->middleware('throttle:20,1,loans-extra')->name('api.loans.extra-payments.store');
        Route::post('loans/{loan}/close', [LoanController::class, 'close'])->whereNumber('loan')->middleware('throttle:20,1,loans-close')->name('api.loans.close');
        Route::post('loans/{loan}/undo', [LoanController::class, 'undo'])->whereNumber('loan')->middleware('throttle:20,1,loans-undo')->name('api.loans.undo');
        Route::post('personal-debts', [PersonalDebtController::class, 'store'])->middleware('throttle:30,1,debts-create')->name('api.personal-debts.store');
        Route::post('personal-debts/{debt}/payments', [PersonalDebtController::class, 'pay'])->whereNumber('debt')->middleware('throttle:30,1,debts-pay')->name('api.personal-debts.payments.store');
        Route::post('projects', [ProjectController::class, 'store'])->middleware('throttle:30,1,projects-create')->name('api.projects.store');
        Route::post('portfolio/trades', [PortfolioController::class, 'store'])->middleware('throttle:30,1,portfolio-create')->name('api.portfolio.trades.store');
    });
    // Krediler ve kişilerle borç (ADR 0043).
    Route::get('loans', [LoanController::class, 'index'])->middleware('throttle:60,1,loans-index');
    Route::get('loans/{loan}', [LoanController::class, 'show'])->whereNumber('loan')->middleware('throttle:60,1,loans-show');
    Route::put('loans/{loan}', [LoanController::class, 'update'])->whereNumber('loan')->middleware('throttle:30,1,loans-update');
    Route::delete('loans/{loan}', [LoanController::class, 'destroy'])->whereNumber('loan')->middleware('throttle:20,1,loans-delete');
    Route::get('personal-debts', [PersonalDebtController::class, 'index'])->middleware('throttle:60,1,debts-index');
    Route::get('personal-debts/{debt}', [PersonalDebtController::class, 'show'])->whereNumber('debt');
    Route::put('personal-debts/{debt}', [PersonalDebtController::class, 'update'])->whereNumber('debt')->middleware('throttle:30,1,debts-update');
    Route::delete('personal-debts/{debt}', [PersonalDebtController::class, 'destroy'])->whereNumber('debt')->middleware('throttle:30,1,debts-delete');
    Route::delete('personal-debts/{debt}/payments/{payment}', [PersonalDebtController::class, 'destroyPayment'])->whereNumber(['debt', 'payment'])->middleware('throttle:30,1,debts-pay-delete');
    // Projeler (ADR 0066).
    Route::get('projects', [ProjectController::class, 'index'])->middleware('throttle:60,1,projects-index');
    Route::get('projects/{project}', [ProjectController::class, 'show'])->whereNumber('project')->middleware('throttle:60,1,projects-show');
    Route::put('projects/{project}', [ProjectController::class, 'update'])->whereNumber('project')->middleware('throttle:30,1,projects-update');
    Route::post('projects/{project}/transactions', [ProjectController::class, 'link'])->whereNumber('project')->middleware('throttle:30,1,projects-link');
    Route::delete('projects/{project}', [ProjectController::class, 'destroy'])->whereNumber('project')->middleware('throttle:30,1,projects-delete');
    // Altın ve döviz portföyü (ADR 0040) ve piyasa fiyatları (ADR 0034).
    Route::get('portfolio', [PortfolioController::class, 'overview'])->middleware('throttle:60,1,portfolio-overview');
    Route::get('portfolio/trades', [PortfolioController::class, 'index'])->middleware('throttle:60,1,portfolio-index');
    Route::get('portfolio/trades/{trade}', [PortfolioController::class, 'show'])->whereNumber('trade')->middleware('throttle:60,1,portfolio-show');
    Route::put('portfolio/trades/{trade}', [PortfolioController::class, 'update'])->whereNumber('trade')->middleware('throttle:30,1,portfolio-update');
    Route::delete('portfolio/trades/{trade}', [PortfolioController::class, 'destroy'])->whereNumber('trade')->middleware('throttle:30,1,portfolio-delete');
    Route::get('market-rates', [MarketRateController::class, 'index']);
    // Borsa bölümü: arama, takip listesi, günler ve hesaplayıcılar (ADR 0077, 0081, 0097-0099). Fiyat vermez.
    Route::get('stocks', [StockController::class, 'index'])->middleware('throttle:60,1,stocks');
    Route::post('stocks', [StockController::class, 'store'])->middleware('throttle:30,1,stock-create');
    Route::get('stocks/watches', [StockWatchController::class, 'index'])->middleware('throttle:60,1,stock-watches');
    Route::put('stocks/watches', [StockWatchController::class, 'save'])->middleware('throttle:60,1,stock-watch-save');
    Route::delete('stocks/watches/{watch}', [StockWatchController::class, 'destroy'])->whereNumber('watch')->middleware('throttle:60,1,stock-watch-delete');
    Route::get('stocks/days', [StockDayController::class, 'index'])->middleware('throttle:60,1,stock-days');
    Route::post('stocks/days', [StockDayController::class, 'store'])->middleware(['throttle:60,1,stock-day-create', EnsureIdempotency::class])->name('api.stock-days.store');
    Route::delete('stocks/days/{day}', [StockDayController::class, 'destroy'])->whereNumber('day')->middleware('throttle:60,1,stock-day-delete');
    Route::get('stocks/start', [StockToolController::class, 'start'])->middleware('throttle:60,1,stock-start');
    Route::post('stocks/calc', [StockToolController::class, 'calc'])->middleware('throttle:60,1,stock-calc');
    Route::get('stocks/dividend-limits', [StockToolController::class, 'dividendLimits'])->middleware('throttle:60,1,stock-dividend-limits');
    // Taksit denemesi (ADR 0042): hesaplar, kaydetmez. Tutarlar adreste görünmesin diye POST.
    Route::post('installment-plans/trial', InstallmentTrialController::class)->middleware('throttle:30,1,installment-trial');
    Route::post('cards/payoff', CardPayoffController::class)->middleware('throttle:30,1,cards-payoff');
    Route::get('cards/payoff-plan', [TrackedPayoffController::class, 'show'])->middleware('throttle:60,1,cards-payoff-plan');
    Route::put('cards/payoff-plan', [TrackedPayoffController::class, 'update'])->middleware('throttle:30,1,cards-payoff-plan-save');
    Route::delete('cards/payoff-plan', [TrackedPayoffController::class, 'destroy'])->middleware('throttle:30,1,cards-payoff-plan-delete');
    // Kira artışı (ADR 0085, 0088).
    Route::get('rents', [RentController::class, 'index'])->middleware('throttle:60,1,rents-index');
    Route::get('rents/candidates', [RentController::class, 'candidates'])->middleware('throttle:60,1,rents-candidates');
    Route::post('rents', [RentController::class, 'store'])->middleware(['throttle:30,1,rents-create', EnsureIdempotency::class])->name('api.rents.store');
    Route::post('rents/{rent}/trial', [RentController::class, 'trial'])->whereNumber('rent')->middleware('throttle:60,1,rents-trial');
    Route::put('rents/{rent}/amount', [RentController::class, 'raise'])->whereNumber('rent')->middleware('throttle:30,1,rents-raise');
    Route::delete('rents/{rent}', [RentController::class, 'destroy'])->whereNumber('rent')->middleware('throttle:30,1,rents-delete');
    // Kira beyanı hazırlığı (ADR 0091, 0092).
    Route::get('rent-tax', [RentTaxController::class, 'show'])->middleware('throttle:60,1,rent-tax');
    Route::get('rent-tax/sources', [RentTaxController::class, 'sources'])->middleware('throttle:60,1,rent-tax-sources');
    Route::put('rent-tax/answers', [RentTaxController::class, 'answers'])->middleware('throttle:30,1,rent-tax-answers');
    Route::post('rent-tax/homes', [RentTaxController::class, 'storeHome'])->middleware(['throttle:30,1,rent-tax-homes-create', EnsureIdempotency::class])->name('api.rent-tax.homes.store');
    Route::put('rent-tax/homes/{home}', [RentTaxController::class, 'updateHome'])->whereNumber('home')->middleware('throttle:30,1,rent-tax-homes-update');
    Route::put('rent-tax/homes/{home}/total', [RentTaxController::class, 'total'])->whereNumber('home')->middleware('throttle:30,1,rent-tax-homes-total');
    Route::delete('rent-tax/homes/{home}', [RentTaxController::class, 'destroyHome'])->whereNumber('home')->middleware('throttle:30,1,rent-tax-homes-delete');
    Route::post('rent-tax/expenses', [RentTaxController::class, 'storeExpense'])->middleware(['throttle:30,1,rent-tax-expenses-create', EnsureIdempotency::class])->name('api.rent-tax.expenses.store');
    Route::delete('rent-tax/expenses/{expense}', [RentTaxController::class, 'destroyExpense'])->whereNumber('expense')->middleware('throttle:30,1,rent-tax-expenses-delete');
    // Garanti ve iade takibi (ADR 0086).
    Route::get('warranties', [WarrantyController::class, 'index'])->middleware('throttle:60,1,warranties-index');
    Route::post('warranties', [WarrantyController::class, 'store'])->middleware(['throttle:30,1,warranties-create', EnsureIdempotency::class])->name('api.warranties.store');
    Route::put('warranties/{warranty}', [WarrantyController::class, 'update'])->whereNumber('warranty')->middleware('throttle:30,1,warranties-update');
    Route::put('warranties/{warranty}/closed', [WarrantyController::class, 'close'])->whereNumber('warranty')->middleware('throttle:30,1,warranties-close');
    Route::delete('warranties/{warranty}', [WarrantyController::class, 'destroy'])->whereNumber('warranty')->middleware('throttle:30,1,warranties-delete');
    // Gün takibi (ADR 0093, 0094).
    Route::get('savings-circles', [SavingsCircleController::class, 'index'])->middleware('throttle:60,1,circles-index');
    Route::post('savings-circles', [SavingsCircleController::class, 'store'])->middleware(['throttle:30,1,circles-create', EnsureIdempotency::class])->name('api.savings-circles.store');
    Route::put('savings-circles/{circle}', [SavingsCircleController::class, 'update'])->whereNumber('circle')->middleware('throttle:30,1,circles-update');
    Route::put('savings-circles/{circle}/missed', [SavingsCircleController::class, 'markMissed'])->whereNumber('circle')->middleware('throttle:30,1,circles-missed');
    Route::put('savings-circles/{circle}/rounds/{number}', [SavingsCircleController::class, 'round'])->whereNumber(['circle', 'number'])->middleware('throttle:30,1,circles-round');
    Route::put('savings-circles/{circle}/rounds/{number}/done', [SavingsCircleController::class, 'mark'])->whereNumber(['circle', 'number'])->middleware('throttle:60,1,circles-mark');
    Route::delete('savings-circles/{circle}', [SavingsCircleController::class, 'destroy'])->whereNumber('circle')->middleware('throttle:30,1,circles-delete');
    // Vadeli hesaplar (ADR 0095, 0096).
    Route::get('term-deposits', [TermDepositController::class, 'index'])->middleware('throttle:60,1,deposits-index');
    Route::post('term-deposits', [TermDepositController::class, 'store'])->middleware(['throttle:30,1,deposits-create', EnsureIdempotency::class])->name('api.term-deposits.store');
    Route::put('term-deposits/{deposit}', [TermDepositController::class, 'update'])->whereNumber('deposit')->middleware('throttle:30,1,deposits-update');
    Route::post('term-deposits/{deposit}/renew', [TermDepositController::class, 'renew'])->whereNumber('deposit')->middleware(['throttle:30,1,deposits-renew', EnsureIdempotency::class])->name('api.term-deposits.renew');
    Route::put('term-deposits/{deposit}/close', [TermDepositController::class, 'close'])->whereNumber('deposit')->middleware('throttle:30,1,deposits-close');
    Route::put('term-deposits/{deposit}/reopen', [TermDepositController::class, 'reopen'])->whereNumber('deposit')->middleware('throttle:30,1,deposits-reopen');
    Route::delete('term-deposits/{deposit}', [TermDepositController::class, 'destroy'])->whereNumber('deposit')->middleware('throttle:30,1,deposits-delete');
    // Maaş ve vergi dilimi (ADR 0100, 0101).
    Route::get('salary', [SalaryController::class, 'show'])->middleware('throttle:60,1,salary');
    Route::put('salary/entries', [SalaryController::class, 'save'])->middleware('throttle:30,1,salary-save');
    Route::delete('salary/entries/{entry}', [SalaryController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:30,1,salary-delete');
    Route::put('salary/link', [SalaryController::class, 'link'])->middleware('throttle:30,1,salary-link');
    Route::delete('salary/link', [SalaryController::class, 'unlink'])->middleware('throttle:30,1,salary-unlink');
    Route::post('salary/link/apply', [SalaryController::class, 'apply'])->middleware(['throttle:30,1,salary-apply', EnsureIdempotency::class])->name('api.salary.apply');
    // Araç takibi (ADR 0089, 0090).
    Route::get('vehicles', [VehicleController::class, 'index'])->middleware('throttle:60,1,vehicles-index');
    Route::post('vehicles', [VehicleController::class, 'store'])->middleware(['throttle:30,1,vehicles-create', EnsureIdempotency::class])->name('api.vehicles.store');
    Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle')->middleware('throttle:30,1,vehicles-update');
    Route::put('vehicles/{vehicle}/mtv', [VehicleController::class, 'mtv'])->whereNumber('vehicle')->middleware('throttle:30,1,vehicles-mtv');
    Route::put('vehicles/{vehicle}/closed', [VehicleController::class, 'close'])->whereNumber('vehicle')->middleware('throttle:30,1,vehicles-close');
    Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle')->middleware('throttle:30,1,vehicles-delete');
    // "Fazladan ödersem?" (ADR 0043): bu da hesaplar, kaydetmez.
    Route::post('loans/payoff', [LoanController::class, 'payoff'])->middleware('throttle:30,1,loans-payoff');
    // Borçlar, portföy, fiyatlar sonu

    // Net varlık, senaryo, mutabakat, bütçe kuralları (ADR 0035, 0036, 0037, 0039, 0041).
    Route::middleware(EnsureIdempotency::class)->group(function () {
        Route::post('net-worth/items', [NetWorthController::class, 'storeItem'])->middleware('throttle:30,1,net-worth-create')->name('api.net-worth.items.store');
        Route::post('scenarios', [ScenarioController::class, 'store'])->middleware('throttle:30,1,scenarios-create')->name('api.scenarios.store');
        Route::post('scenarios/{scenario}/copy', [ScenarioController::class, 'copy'])->whereNumber('scenario')->middleware('throttle:30,1,scenarios-copy')->name('api.scenarios.copy');
        Route::post('scenarios/{scenario}/changes', [ScenarioController::class, 'storeChange'])->whereNumber('scenario')
            ->middleware('throttle:30,1,scenarios-change-create')->name('api.scenarios.changes.store');
        // Kalan fark için gelir/gider yazabilir.
        Route::post('accounts/{account}/reconciliation/complete', [ReconciliationController::class, 'complete'])->whereNumber('account')
            ->middleware('throttle:30,1,reconciliation-complete')->name('api.accounts.reconciliation.complete');
    });
    Route::get('net-worth', [NetWorthController::class, 'show'])->middleware('throttle:60,1,net-worth-show')->name('api.net-worth.show');
    Route::get('net-worth/items', [NetWorthController::class, 'items'])->name('api.net-worth.items.index');
    Route::prefix('net-worth/items/{item}')->whereNumber(['item', 'value'])->group(function () {
        Route::get('/', [NetWorthController::class, 'showItem'])->name('api.net-worth.items.show');
        Route::put('/', [NetWorthController::class, 'updateItem'])->middleware('throttle:30,1,net-worth-item-edit')->name('api.net-worth.items.update');
        Route::delete('/', [NetWorthController::class, 'destroyItem'])->middleware('throttle:30,1,net-worth-item-edit')->name('api.net-worth.items.destroy');
        Route::put('values', [NetWorthController::class, 'saveValue'])->middleware('throttle:60,1,net-worth-value')->name('api.net-worth.items.values.save');
        Route::delete('values/{value}', [NetWorthController::class, 'destroyValue'])->middleware('throttle:30,1,net-worth-value-delete')->name('api.net-worth.items.values.destroy');
    });
    Route::get('scenarios', [ScenarioController::class, 'index'])->middleware('throttle:60,1,scenarios-index')->name('api.scenarios.index');
    Route::prefix('scenarios/{scenario}')->whereNumber(['scenario', 'change'])->group(function () {
        Route::get('/', [ScenarioController::class, 'show'])->middleware('throttle:60,1,scenarios-show')->name('api.scenarios.show');
        Route::put('/', [ScenarioController::class, 'update'])->middleware('throttle:30,1,scenarios-edit')->name('api.scenarios.update');
        Route::delete('/', [ScenarioController::class, 'destroy'])->middleware('throttle:30,1,scenarios-edit')->name('api.scenarios.destroy');
        Route::put('changes/{change}', [ScenarioController::class, 'updateChange'])->middleware('throttle:30,1,scenarios-change-edit')->name('api.scenarios.changes.update');
        Route::delete('changes/{change}', [ScenarioController::class, 'destroyChange'])->middleware('throttle:30,1,scenarios-change-edit')->name('api.scenarios.changes.destroy');
    });
    Route::prefix('accounts/{account}')->whereNumber(['account', 'reconciliation'])->group(function () {
        Route::get('reconciliation', [ReconciliationController::class, 'show'])->middleware('throttle:60,1,reconciliation-show')->name('api.accounts.reconciliation.show');
        Route::post('reconciliation', [ReconciliationController::class, 'start'])->middleware('throttle:30,1,reconciliation-start')->name('api.accounts.reconciliation.start');
        Route::get('reconciliations', [ReconciliationController::class, 'history'])->name('api.accounts.reconciliations.index');
        Route::delete('reconciliations/{reconciliation}', [ReconciliationController::class, 'destroy'])
            ->middleware('throttle:30,1,reconciliation-delete')->name('api.accounts.reconciliations.destroy');
    });
    Route::get('budget-periods/suggestion', [BudgetRuleController::class, 'suggestPeriod'])->name('api.budget-periods.suggestion');
    Route::get('budget-periods/{month}', [BudgetRuleController::class, 'period'])->where('month', 'current|(20\d{2}|2100)-(0[1-9]|1[0-2])')->name('api.budget-periods.show');
    Route::put('budget-periods/{month}', [BudgetRuleController::class, 'movePeriod'])->where('month', '(20\d{2}|2100)-(0[1-9]|1[0-2])')
        ->middleware('throttle:20,1,budget-period-move')->name('api.budget-periods.update');
    Route::get('budget-rollovers', [BudgetRuleController::class, 'rollovers'])->name('api.budget-rollovers.index');
    Route::delete('budget-rollovers/{category}', [BudgetRuleController::class, 'destroyRollover'])->whereNumber('category')
        ->middleware('throttle:20,1,budget-rollover-remove')->name('api.budget-rollovers.destroy');
    Route::put('budgets/{budget}/rollover', [BudgetRuleController::class, 'saveRollover'])->whereNumber('budget')
        ->middleware('throttle:20,1,budget-rollover')->name('api.budgets.rollover.update');
    Route::delete('budgets/{budget}/rollover', [BudgetRuleController::class, 'removeRollover'])->whereNumber('budget')
        ->middleware('throttle:20,1,budget-rollover')->name('api.budgets.rollover.destroy');

    Route::get('expense-classifications', [ExpenseClassificationController::class, 'index'])->middleware('throttle:60,1,expense-classifications');
    Route::post('expense-classifications/preview', [ExpenseClassificationController::class, 'preview'])->middleware('throttle:30,1,expense-classifications-preview');
    Route::put('expense-classifications', [ExpenseClassificationController::class, 'save'])->middleware('throttle:30,1,expense-classifications-save');
    Route::put('categories/{category}/classification', [ExpenseClassificationController::class, 'update'])->whereNumber('category')
        ->middleware('throttle:60,1,category-classification');

    Route::get('calendar', [PlanningController::class, 'calendar']);
    Route::get('cashflow/forecast', [PlanningController::class, 'forecast']);
    Route::get('insights', [InsightController::class, 'index'])->middleware('throttle:60,1,insights');
    Route::put('insights/preferences', [InsightController::class, 'preferences'])->middleware('throttle:30,1,insights-preferences');
    Route::post('insights/refresh', [InsightController::class, 'refresh'])->middleware('throttle:10,1,insights-refresh');
    Route::get('insights/{insight}', [InsightController::class, 'show'])->whereNumber('insight')->middleware('throttle:60,1,insights-show');
    Route::post('insights/{insight}/read', [InsightController::class, 'read'])->whereNumber('insight')->middleware('throttle:60,1,insights-read');
    Route::post('insights/{insight}/dismiss', [InsightController::class, 'dismiss'])->whereNumber('insight')->middleware('throttle:60,1,insights-dismiss');
    Route::post('insights/{insight}/snooze', [InsightController::class, 'snooze'])->whereNumber('insight')->middleware('throttle:60,1,insights-snooze');
    Route::post('insights/{insight}/restore', [InsightController::class, 'restore'])->whereNumber('insight')->middleware('throttle:60,1,insights-restore');
    Route::get('financial-health', [FinancialHealthController::class, 'show'])->middleware('throttle:60,1,financial-health');
    Route::get('financial-health/history', [FinancialHealthController::class, 'history'])->middleware('throttle:60,1,financial-health-history');
    Route::get('emergency-fund', [EmergencyFundController::class, 'show'])->middleware('throttle:60,1,emergency-fund');
    Route::put('emergency-fund/settings', [EmergencyFundController::class, 'update'])->middleware('throttle:30,1,emergency-fund-settings');
    Route::post('emergency-fund/goal', [EmergencyFundController::class, 'goal'])->middleware('throttle:10,1,emergency-fund-goal');
    Route::get('spending-plan', [SpendingPlanController::class, 'show'])->middleware('throttle:60,1,spending-plan');
    Route::put('spending-plan/settings', [SpendingPlanController::class, 'update'])->middleware('throttle:30,1,spending-plan-settings');

    Route::prefix('reports')->group(function () {
        Route::get('period', [ReportController::class, 'period'])->middleware('throttle:60,1,reports-period');
        Route::get('summary', [ReportController::class, 'summary']);
        Route::get('category-breakdown', [ReportController::class, 'categoryBreakdown']);
        Route::get('trend', [ReportController::class, 'trend']);
        Route::get('daily', [ReportController::class, 'daily']);
    });

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead']);

    // Bu telefonun anlık bildirim ayarı (ADR 0083). Demo hesabına bildirim gönderilmez.
    Route::get('profile/push-device', [PushDeviceController::class, 'show']);
    Route::put('profile/push-device', [PushDeviceController::class, 'update'])->middleware(['throttle:20,1,push-device', RestrictDemoAccount::class]);
    Route::delete('profile/push-device', [PushDeviceController::class, 'destroy'])->middleware('throttle:20,1,push-device-delete');

    Route::get('profile', [UserController::class, 'profile']);
    Route::put('profile', [UserController::class, 'updateProfile'])->middleware(['throttle:10,1,profile-update', RestrictDemoAccount::class]);
    Route::delete('profile/email-change', [UserController::class, 'cancelEmailChange'])->middleware(RestrictDemoAccount::class);
    Route::put('profile/password', [UserController::class, 'updatePassword'])
        ->middleware(['throttle:6,1,password-change', RestrictDemoAccount::class]);
    Route::post('profile/photo', [UserController::class, 'updateProfilePhoto'])->middleware(RestrictDemoAccount::class);
    Route::delete('profile/photo', [UserController::class, 'deleteProfilePhoto'])->middleware(RestrictDemoAccount::class);

    // İki adımlı doğrulama: demo hesabında kapalı, şifre gerektiren uçlar hız sınırlı.
    Route::middleware(['throttle:6,1,two-factor-manage', RestrictDemoAccount::class])->group(function () {
        Route::post('profile/two-factor', [TwoFactorController::class, 'store']);
        Route::post('profile/two-factor/confirm', [TwoFactorController::class, 'confirm']);
        Route::delete('profile/two-factor', [TwoFactorController::class, 'destroy']);
        Route::post('profile/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes']);
    });

    // Kişisel veri hakları: verilerin kopyası ve hesap silme. Demo hesabında kapalı.
    Route::middleware(RestrictDemoAccount::class)->group(function () {
        Route::post('profile/export', [AccountDataController::class, 'export'])->middleware('throttle:data-export');
        Route::post('profile/deletion', [AccountDataController::class, 'requestDeletion'])->middleware('throttle:6,1,account-deletion');
        Route::delete('profile/deletion', [AccountDataController::class, 'cancelDeletion'])->middleware('throttle:6,1,account-deletion');
    });

    Route::get('settings', [UserController::class, 'settings']);
    Route::put('settings', [UserController::class, 'updateSettings']);
});

// whereNumber yalnızca "rakam mı" diye bakar; 64 bite sığmayan numara PHP'de 500 verirdi. Artık 404.
foreach (Route::getRoutes()->getRoutes() as $route) {
    foreach ($route->wheres as $name => $pattern) {
        if ($pattern === '[0-9]+') {
            $route->where($name, '[0-9]{1,18}');
        }
    }
}
