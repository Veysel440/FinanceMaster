<?php

use App\Http\Controllers\Web\AccountController;
use App\Http\Controllers\Web\Auth\PasswordResetController;
use App\Http\Controllers\Web\Auth\RegisterController;
use App\Http\Controllers\Web\Auth\SessionController;
use App\Http\Controllers\Web\BudgetController;
use App\Http\Controllers\Web\CalendarController;
use App\Http\Controllers\Web\CardController;
use App\Http\Controllers\Web\CardPayoffController;
use App\Http\Controllers\Web\CashflowController;
use App\Http\Controllers\Web\CategoryController;
use App\Http\Controllers\Web\DashboardController;
use App\Http\Controllers\Web\DebtController;
use App\Http\Controllers\Web\EmailChangeController;
use App\Http\Controllers\Web\EmergencyFundController;
use App\Http\Controllers\Web\ExpenseClassController;
use App\Http\Controllers\Web\FinancialHealthController;
use App\Http\Controllers\Web\GoalController;
use App\Http\Controllers\Web\ImportController;
use App\Http\Controllers\Web\InflationController;
use App\Http\Controllers\Web\InsightController;
use App\Http\Controllers\Web\InstallmentTrialController;
use App\Http\Controllers\Web\LoanController;
use App\Http\Controllers\Web\NetWorthController;
use App\Http\Controllers\Web\NotificationController;
use App\Http\Controllers\Web\PortfolioController;
use App\Http\Controllers\Web\PreferenceController;
use App\Http\Controllers\Web\ProfileController;
use App\Http\Controllers\Web\ProfilePhotoFileController;
use App\Http\Controllers\Web\ProjectController;
use App\Http\Controllers\Web\RateController;
use App\Http\Controllers\Web\ReconciliationController;
use App\Http\Controllers\Web\RecurringController;
use App\Http\Controllers\Web\RentController;
use App\Http\Controllers\Web\RentTaxController;
use App\Http\Controllers\Web\ReportController;
use App\Http\Controllers\Web\RuleController;
use App\Http\Controllers\Web\SalaryController;
use App\Http\Controllers\Web\SavingsCircleController;
use App\Http\Controllers\Web\ScenarioController;
use App\Http\Controllers\Web\SettingsController;
use App\Http\Controllers\Web\SmsController;
use App\Http\Controllers\Web\SpendingPlanController;
use App\Http\Controllers\Web\StockController;
use App\Http\Controllers\Web\StockDayController;
use App\Http\Controllers\Web\StockWatchController;
use App\Http\Controllers\Web\SubscriptionController;
use App\Http\Controllers\Web\TermDepositController;
use App\Http\Controllers\Web\TransactionController;
use App\Http\Controllers\Web\TransferController;
use App\Http\Controllers\Web\VehicleController;
use App\Http\Controllers\Web\WarrantyController;
use App\Http\Controllers\Web\WelcomeController;
use App\Http\Controllers\Web\YearReviewController;
use App\Http\Controllers\Web\ZakatController;
use App\Http\Middleware\ConfirmDeletion;
use App\Http\Middleware\ResolveLocale;
use App\Http\Middleware\RestrictDemoWeb;
use App\Http\Middleware\SubmitOnce;
use App\Models\Loan;
use App\Models\NetWorthItem;
use App\Models\PersonalDebt;
use App\Models\Project;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\SavingsCircle;
use App\Models\StockDay;
use App\Models\StockWatch;
use App\Models\TermDeposit;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\ZakatPayment;
use App\Models\ZakatYear;
use Illuminate\Support\Facades\Route;

/*
 * Blade arayüzü. Yollar eski Next.js ön yüzüyle aynıdır: e-postalardaki
 * bağlantılar (FRONTEND_URL + /login, /sifre-yenile, /budgets …) değişmeden
 * çalışır. Hız sınırları API'deki karşılıklarıyla aynıdır.
 */

Route::middleware('guest')->group(function () {
    Route::get('login', [SessionController::class, 'create'])->name('login');
    Route::post('login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login.store');

    Route::get('iki-adimli-dogrulama', [SessionController::class, 'twoFactor'])->name('two-factor.create');
    Route::post('iki-adimli-dogrulama', [SessionController::class, 'verifyTwoFactor'])->middleware('throttle:two-factor')->name('two-factor.store');
    Route::post('iki-adimli-dogrulama/vazgec', [SessionController::class, 'cancelTwoFactor'])->name('two-factor.cancel');

    Route::post('demo', [SessionController::class, 'startDemo'])->middleware('throttle:3,10,demo-start')->name('demo.start');

    Route::get('register', [RegisterController::class, 'create'])->name('register');
    Route::post('register', [RegisterController::class, 'store'])->middleware('throttle:10,1,register')->name('register.store');

    Route::get('sifremi-unuttum', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('sifremi-unuttum', [PasswordResetController::class, 'email'])->middleware('throttle:forgot-password')->name('password.email');
    Route::get('sifre-yenile', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('sifre-yenile', [PasswordResetController::class, 'update'])->middleware('throttle:reset-password')->name('password.update');
});

Route::post('dil', [PreferenceController::class, 'locale'])->middleware('throttle:20,1,locale')->name('locale.update');

// Paylaşım hedefinin yedeği (ADR 0021): service worker kuruluysa istek buraya
// hiç gelmez. Gövde okunmaz. Web grubu dışında: başka bir siteden gönderilen
// form oturum çerezini taşımaz (SameSite) ve yeni bir boş oturum açıp
// kullanıcıyı çıkarırdı; burada çerez yazılmaz.
Route::post('paylas', fn () => redirect()->route('sms.index', status: 303))->withoutMiddleware('web')->name('share.fallback');

// Profil fotoğrafı: yalnızca storage:link yapılamayan sunucuda buraya düşer (ADR 0033).
Route::get('storage/profile-photos/{name}', ProfilePhotoFileController::class)
    ->where('name', ProfilePhotoFileController::NAME)->withoutMiddleware('web')->name('profile.photo.file');

// Açık sayfalardaki fiyatları yeniler (ADR 0034). Herkese açık piyasa verisi;
// web grubu dışında: yenileme oturumun süresini uzatmaz, çerez yazmaz.
Route::get('rates/parca/{variant}/{locale}', [RateController::class, 'fragment'])
    ->whereIn('variant', RateController::VARIANTS)->whereIn('locale', ResolveLocale::SUPPORTED)
    ->withoutMiddleware('web')->middleware('throttle:120,1,rates-fragment')->name('rates.fragment');

// Gizlilik bildirimi (KVKK): herkese açık, sabit sayfa.
Route::view('gizlilik', 'privacy')->name('privacy');

// Hesap silme adımları: mağaza kaydına yazılan adres, herkese açık sabit sayfa.
Route::view('hesap-silme', 'account-deletion')->name('account-deletion');

// E-posta değişikliği onayı: oturumla da oturumsuz da açılır; yetki bağlantıdaki belirteçtir.
Route::get('email-dogrula', [EmailChangeController::class, 'show'])->name('email-change.show');
Route::post('email-dogrula', [EmailChangeController::class, 'confirm'])->middleware('throttle:6,1,web-email-change-confirm')->name('email-change.confirm');

// Oturumlu sayfalar API ile aynı kullanıcı başı sınırı paylaşır (throttle:api, 120/dk).
Route::middleware(['auth', 'throttle:api'])->group(function () {
    Route::post('logout', [SessionController::class, 'destroy'])->name('logout');
    Route::post('gizlilik-modu', [PreferenceController::class, 'privacy'])->middleware('throttle:30,1,privacy-mode')->name('privacy.toggle');

    // Faz 1'de genel bakış sayfası buraya gelir.
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('categories', [CategoryController::class, 'index'])->name('categories.index');
    Route::post('categories', [CategoryController::class, 'store'])->name('categories.store');
    Route::put('categories/{category}', [CategoryController::class, 'update'])->whereNumber('category')->name('categories.update');
    Route::delete('categories/{category}', [CategoryController::class, 'destroy'])->whereNumber('category')->name('categories.destroy');

    Route::get('accounts', [AccountController::class, 'index'])->name('accounts.index');
    Route::post('accounts', [AccountController::class, 'store'])->middleware(SubmitOnce::class)->name('accounts.store');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->whereNumber('account')->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->whereNumber('account')->name('accounts.destroy');
    Route::post('accounts/{account}/restore', [AccountController::class, 'restore'])->whereNumber('account')->name('accounts.restore');

    // Para hareketi oluşturan formlar bir kez işlenir (SubmitOnce).
    Route::prefix('accounts/{account}/mutabakat')->whereNumber(['account', 'reconciliation'])->group(function () {
        Route::get('/', [ReconciliationController::class, 'show'])->middleware('throttle:60,1,web-reconcile')->name('accounts.reconcile');
        Route::post('/', [ReconciliationController::class, 'start'])->middleware('throttle:30,1,web-reconcile-start')->name('accounts.reconcile.start');
        Route::post('tamamla', [ReconciliationController::class, 'complete'])->middleware('throttle:30,1,web-reconcile-complete')->name('accounts.reconcile.complete');
        Route::delete('{reconciliation}', [ReconciliationController::class, 'destroy'])->middleware('throttle:30,1,web-reconcile-delete')->name('accounts.reconcile.destroy');
    });
    Route::post('transfers', [TransferController::class, 'store'])->middleware(SubmitOnce::class)->name('transfers.store');
    Route::delete('transfers/{transfer}', [TransferController::class, 'destroy'])->whereNumber('transfer')->name('transfers.destroy');

    Route::get('transactions', [TransactionController::class, 'index'])->name('transactions.index');
    Route::get('transactions/yeni', [TransactionController::class, 'create'])->name('transactions.create');
    Route::post('transactions', [TransactionController::class, 'store'])->middleware(SubmitOnce::class)->name('transactions.store');
    Route::get('transactions/{transaction}/duzenle', [TransactionController::class, 'edit'])->whereNumber('transaction')->name('transactions.edit');
    Route::put('transactions/{transaction}', [TransactionController::class, 'update'])->whereNumber('transaction')->name('transactions.update');
    Route::get('transactions/{transaction}/iade', [TransactionController::class, 'refundForm'])->whereNumber('transaction')->name('transactions.refund');
    Route::post('transactions/{transaction}/iade', [TransactionController::class, 'refund'])->middleware(SubmitOnce::class)->whereNumber('transaction')->name('transactions.refund.store');
    Route::delete('transactions/{transaction}', [TransactionController::class, 'destroy'])->whereNumber('transaction')->name('transactions.destroy');

    Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::post('budgets/kopyala', [BudgetController::class, 'copy'])->name('budgets.copy');
    Route::put('budgets/donem', [BudgetController::class, 'period'])->middleware('throttle:20,1,web-budget-period')->name('budgets.period');
    Route::put('budgets/donem/{month}', [BudgetController::class, 'movePeriod'])->where('month', '(20\d{2}|2100)-(0[1-9]|1[0-2])')
        ->middleware('throttle:20,1,web-budget-move')->name('budgets.period.move');
    Route::put('budgets/{budget}/devir', [BudgetController::class, 'rollover'])->whereNumber('budget')
        ->middleware('throttle:20,1,web-budget-rollover')->name('budgets.rollover');
    Route::delete('budgets/devir/{category}', [BudgetController::class, 'removeRollover'])->whereNumber('category')
        ->middleware('throttle:20,1,web-budget-rollover-remove')->name('budgets.rollover.destroy');
    Route::put('budgets/{budget}', [BudgetController::class, 'update'])->whereNumber('budget')->name('budgets.update');
    Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->whereNumber('budget')->name('budgets.destroy');

    Route::get('goals', [GoalController::class, 'index'])->name('goals.index');
    Route::post('goals', [GoalController::class, 'store'])->middleware(SubmitOnce::class)->name('goals.store');
    Route::prefix('goals/{goal}')->whereNumber('goal')->group(function () {
        Route::get('/', [GoalController::class, 'show'])->name('goals.show');
        Route::put('/', [GoalController::class, 'update'])->name('goals.update');
        Route::delete('/', [GoalController::class, 'destroy'])->name('goals.destroy');
        Route::post('restore', [GoalController::class, 'restore'])->name('goals.restore');
        Route::post('katki', [GoalController::class, 'contribute'])->middleware(SubmitOnce::class)->name('goals.contributions.store');
        Route::delete('katki/{contribution}', [GoalController::class, 'removeContribution'])->whereNumber('contribution')->name('goals.contributions.destroy');
        Route::put('otomatik', [GoalController::class, 'saveAutosave'])->name('goals.autosave.update');
        Route::delete('otomatik', [GoalController::class, 'removeAutosave'])->name('goals.autosave.destroy');
        Route::post('otomatik/{run}/geri-al', [GoalController::class, 'reverseRun'])->whereNumber('run')->name('goals.autosave.reverse');
    });

    Route::get('recurring', [RecurringController::class, 'index'])->name('recurring.index');
    Route::post('recurring', [RecurringController::class, 'store'])->middleware(SubmitOnce::class)->name('recurring.store');
    Route::put('recurring/{recurring_rule}', [RecurringController::class, 'update'])->whereNumber('recurring_rule')->name('recurring.update');
    Route::post('recurring/{recurring_rule}/durum', [RecurringController::class, 'pause'])->whereNumber('recurring_rule')->name('recurring.pause');
    // Tekrar bir kez kapanır, ikinci gönderim çakışma alır: SubmitOnce gerekmez.
    Route::post('recurring/{recurring_rule}/bekleyen/{date}', [RecurringController::class, 'pay'])
        ->whereNumber('recurring_rule')->where('date', '\d{4}-\d{2}-\d{2}')->name('recurring.pay');
    Route::post('recurring/{recurring_rule}/bekleyen/{date}/atla', [RecurringController::class, 'skip'])
        ->whereNumber('recurring_rule')->where('date', '\d{4}-\d{2}-\d{2}')->name('recurring.skip');
    Route::delete('recurring/{recurring_rule}', [RecurringController::class, 'destroy'])->whereNumber('recurring_rule')->name('recurring.destroy');
    Route::post('recurring/oneri/{key}/ekle', [RecurringController::class, 'accept'])
        ->where('key', '[0-9a-f]{16}')->middleware('throttle:20,1,web-recurring-suggestion-accept')->name('recurring.suggestions.accept');
    Route::post('recurring/oneri/{key}/gizle', [RecurringController::class, 'dismiss'])
        ->where('key', '[0-9a-f]{16}')->middleware('throttle:20,1,web-recurring-suggestion-dismiss')->name('recurring.suggestions.dismiss');

    // Kira artışı (ADR 0085).
    Route::get('rent', [RentController::class, 'index'])->middleware('throttle:60,1,web-rent')->name('rent.index');
    Route::post('rent', [RentController::class, 'store'])->middleware('throttle:30,1,web-rent-save')->name('rent.store');
    Route::post('rent/{rent}/dene', [RentController::class, 'try'])->whereNumber('rent')->middleware('throttle:30,1,web-rent-try')->name('rent.try');
    Route::put('rent/{rent}/tutar', [RentController::class, 'raise'])->whereNumber('rent')->middleware('throttle:30,1,web-rent-raise')->name('rent.raise');
    Route::delete('rent/{rent}', [RentController::class, 'destroy'])->whereNumber('rent')->middleware('throttle:30,1,web-rent-remove')->name('rent.destroy');

    // Kira beyanı hazırlığı (ADR 0091).
    Route::get('rent-tax', [RentTaxController::class, 'index'])->middleware('throttle:60,1,web-rent-tax')->name('rent-tax.index');
    Route::put('rent-tax/sorular', [RentTaxController::class, 'answers'])->middleware('throttle:30,1,web-rent-tax-answers')->name('rent-tax.answers');
    Route::get('rent-tax/ozet', [RentTaxController::class, 'summary'])->middleware('throttle:60,1,web-rent-tax-summary')->name('rent-tax.summary');
    Route::post('rent-tax/giderler', [RentTaxController::class, 'storeExpense'])->middleware(['throttle:30,1,web-rent-expense-create', SubmitOnce::class])->name('rent-tax.expenses.store');
    Route::delete('rent-tax/giderler/{expense}', [RentTaxController::class, 'destroyExpense'])->whereNumber('expense')->middleware(['throttle:30,1,web-rent-expense-delete', ConfirmDeletion::class.':'.RentalHomeExpense::class])->name('rent-tax.expenses.destroy');
    Route::post('rent-tax/evler', [RentTaxController::class, 'store'])->middleware(['throttle:30,1,web-rental-home-create', SubmitOnce::class])->name('rent-tax.homes.store');
    Route::put('rent-tax/evler/{home}', [RentTaxController::class, 'update'])->whereNumber('home')->middleware('throttle:30,1,web-rental-home-edit')->name('rent-tax.homes.update');
    Route::put('rent-tax/evler/{home}/toplam', [RentTaxController::class, 'total'])->whereNumber('home')->middleware('throttle:30,1,web-rental-home-total')->name('rent-tax.homes.total');
    Route::delete('rent-tax/evler/{home}', [RentTaxController::class, 'destroy'])->whereNumber('home')->middleware(['throttle:30,1,web-rental-home-edit', ConfirmDeletion::class.':'.RentalHome::class])->name('rent-tax.homes.destroy');

    // Garanti ve iade takibi (ADR 0086).
    Route::get('warranties', [WarrantyController::class, 'index'])->middleware('throttle:60,1,web-warranties')->name('warranties.index');
    Route::post('warranties', [WarrantyController::class, 'store'])->middleware(['throttle:30,1,web-warranty-create', SubmitOnce::class])->name('warranties.store');
    Route::put('warranties/{warranty}', [WarrantyController::class, 'update'])->whereNumber('warranty')->middleware('throttle:30,1,web-warranty-edit')->name('warranties.update');
    Route::put('warranties/{warranty}/kapat', [WarrantyController::class, 'close'])->whereNumber('warranty')->middleware('throttle:30,1,web-warranty-close')->name('warranties.close');
    Route::delete('warranties/{warranty}', [WarrantyController::class, 'destroy'])->whereNumber('warranty')->middleware(['throttle:30,1,web-warranty-edit', ConfirmDeletion::class.':'.Warranty::class])->name('warranties.destroy');

    // Araçlar ve son günleri (ADR 0089).
    // Gün takibi (ADR 0093).
    // Maaş ve vergi dilimi (ADR 0100): düzenli gelir yalnızca onayla değişir (ADR 0101).
    Route::get('salary', [SalaryController::class, 'index'])->middleware('throttle:60,1,web-salary')->name('salary.index');
    Route::post('salary', [SalaryController::class, 'store'])->middleware('throttle:30,1,web-salary-save')->name('salary.store');
    Route::put('salary/link', [SalaryController::class, 'link'])->middleware('throttle:30,1,web-salary-link')->name('salary.link');
    Route::delete('salary/link', [SalaryController::class, 'unlink'])->middleware('throttle:30,1,web-salary-unlink')->name('salary.unlink');
    Route::post('salary/link/apply', [SalaryController::class, 'apply'])->middleware('throttle:30,1,web-salary-apply')->name('salary.apply');
    Route::delete('salary/{entry}', [SalaryController::class, 'destroy'])->whereNumber('entry')->middleware('throttle:30,1,web-salary-delete')->name('salary.destroy');
    Route::get('zakat', [ZakatController::class, 'index'])->middleware('throttle:60,1,web-zakat')->name('zakat.index');
    Route::put('zakat/settings', [ZakatController::class, 'settings'])->middleware('throttle:30,1,web-zakat-settings')->name('zakat.settings');
    Route::post('zakat/years', [ZakatController::class, 'record'])->middleware('throttle:10,1,web-zakat-year')->name('zakat.years.store');
    Route::delete('zakat/years/{year}', [ZakatController::class, 'destroyYear'])->whereNumber('year')->middleware(['throttle:30,1,web-zakat-year-delete', ConfirmDeletion::class.':'.ZakatYear::class])->name('zakat.years.destroy');
    Route::post('zakat/payments', [ZakatController::class, 'pay'])->middleware(['throttle:30,1,web-zakat-pay', SubmitOnce::class])->name('zakat.payments.store');
    Route::delete('zakat/payments/{payment}', [ZakatController::class, 'destroyPayment'])->whereNumber('payment')->middleware(['throttle:30,1,web-zakat-pay-delete', ConfirmDeletion::class.':'.ZakatPayment::class])->name('zakat.payments.destroy');

    Route::get('term-deposits', [TermDepositController::class, 'index'])->middleware('throttle:60,1,web-deposits')->name('deposits.index');
    Route::post('term-deposits', [TermDepositController::class, 'store'])->middleware(['throttle:30,1,web-deposit-create', SubmitOnce::class])->name('deposits.store');
    Route::put('term-deposits/{deposit}', [TermDepositController::class, 'update'])->whereNumber('deposit')->middleware('throttle:30,1,web-deposit-edit')->name('deposits.update');
    Route::post('term-deposits/{deposit}/yenile', [TermDepositController::class, 'renew'])->whereNumber('deposit')->middleware(['throttle:30,1,web-deposit-renew', SubmitOnce::class])->name('deposits.renew');
    Route::put('term-deposits/{deposit}/kapat', [TermDepositController::class, 'close'])->whereNumber('deposit')->middleware('throttle:30,1,web-deposit-close')->name('deposits.close');
    Route::put('term-deposits/{deposit}/ac', [TermDepositController::class, 'reopen'])->whereNumber('deposit')->middleware('throttle:30,1,web-deposit-reopen')->name('deposits.reopen');
    Route::delete('term-deposits/{deposit}', [TermDepositController::class, 'destroy'])->whereNumber('deposit')->middleware(['throttle:30,1,web-deposit-edit', ConfirmDeletion::class.':'.TermDeposit::class])->name('deposits.destroy');

    Route::get('savings-circles', [SavingsCircleController::class, 'index'])->middleware('throttle:60,1,web-circles')->name('circles.index');
    Route::post('savings-circles', [SavingsCircleController::class, 'store'])->middleware(['throttle:30,1,web-circle-create', SubmitOnce::class])->name('circles.store');
    Route::put('savings-circles/{circle}', [SavingsCircleController::class, 'update'])->whereNumber('circle')->middleware('throttle:30,1,web-circle-edit')->name('circles.update');
    Route::put('savings-circles/{circle}/gecmis', [SavingsCircleController::class, 'markMissed'])->whereNumber('circle')->middleware('throttle:30,1,web-circle-missed')->name('circles.missed');
    Route::put('savings-circles/{circle}/donemler/{number}', [SavingsCircleController::class, 'round'])->whereNumber(['circle', 'number'])->middleware('throttle:30,1,web-circle-round')->name('circles.round');
    Route::put('savings-circles/{circle}/donemler/{number}/isaret', [SavingsCircleController::class, 'mark'])->whereNumber(['circle', 'number'])->middleware('throttle:60,1,web-circle-mark')->name('circles.mark');
    Route::delete('savings-circles/{circle}', [SavingsCircleController::class, 'destroy'])->whereNumber('circle')->middleware(['throttle:30,1,web-circle-edit', ConfirmDeletion::class.':'.SavingsCircle::class])->name('circles.destroy');

    Route::get('vehicles', [VehicleController::class, 'index'])->middleware('throttle:60,1,web-vehicles')->name('vehicles.index');
    Route::post('vehicles', [VehicleController::class, 'store'])->middleware(['throttle:30,1,web-vehicle-create', SubmitOnce::class])->name('vehicles.store');
    Route::put('vehicles/{vehicle}', [VehicleController::class, 'update'])->whereNumber('vehicle')->middleware('throttle:30,1,web-vehicle-edit')->name('vehicles.update');
    Route::put('vehicles/{vehicle}/mtv', [VehicleController::class, 'mtv'])->whereNumber('vehicle')->middleware('throttle:30,1,web-vehicle-mtv')->name('vehicles.mtv');
    Route::put('vehicles/{vehicle}/kapat', [VehicleController::class, 'close'])->whereNumber('vehicle')->middleware('throttle:30,1,web-vehicle-close')->name('vehicles.close');
    Route::delete('vehicles/{vehicle}', [VehicleController::class, 'destroy'])->whereNumber('vehicle')->middleware(['throttle:30,1,web-vehicle-edit', ConfirmDeletion::class.':'.Vehicle::class])->name('vehicles.destroy');

    Route::get('subscriptions', [SubscriptionController::class, 'index'])->middleware('throttle:60,1,web-subscriptions')->name('subscriptions.index');
    Route::put('subscriptions/{recurring_rule}/isaretler', [SubscriptionController::class, 'updateDetail'])->whereNumber('recurring_rule')->middleware('throttle:60,1,web-subscriptions-detail')->name('subscriptions.detail');
    Route::post('subscriptions/{recurring_rule}/iptal', [SubscriptionController::class, 'cancel'])->whereNumber('recurring_rule')->middleware('throttle:30,1,web-subscriptions-cancel')->name('subscriptions.cancel');
    Route::post('subscriptions/{recurring_rule}/yeniden-baslat', [SubscriptionController::class, 'restart'])->whereNumber('recurring_rule')->middleware('throttle:30,1,web-subscriptions-restart')->name('subscriptions.restart');
    Route::post('subscriptions/{recurring_rule}/eslestir', [SubscriptionController::class, 'link'])->whereNumber('recurring_rule')->middleware('throttle:30,1,web-subscriptions-link')->name('subscriptions.link');
    Route::post('subscriptions/{recurring_rule}/fiyat', [SubscriptionController::class, 'applyPrice'])->whereNumber('recurring_rule')->name('subscriptions.price');
    Route::get('year-review', YearReviewController::class)->middleware('throttle:60,1,web-year-review')->name('year-review.index');

    Route::get('expense-classes', [ExpenseClassController::class, 'show'])->middleware('throttle:60,1,web-expense-classes')->name('expense-classes.index');
    Route::post('expense-classes/onizleme', [ExpenseClassController::class, 'preview'])->middleware('throttle:60,1,web-expense-classes-preview')->name('expense-classes.preview');
    Route::put('expense-classes', [ExpenseClassController::class, 'update'])->middleware('throttle:30,1,web-expense-classes-save')->name('expense-classes.update');

    Route::get('calendar', CalendarController::class)->name('calendar.index');
    Route::get('cashflow', CashflowController::class)->middleware('throttle:60,1,web-cashflow')->name('cashflow.index');
    Route::get('spending-plan', [SpendingPlanController::class, 'index'])->middleware('throttle:60,1,web-spending-plan')->name('spending-plan.index');
    Route::get('insights', [InsightController::class, 'index'])->middleware('throttle:60,1,web-insights')->name('insights.index');
    Route::post('insights/yenile', [InsightController::class, 'refresh'])->middleware('throttle:10,1,web-insights-refresh')->name('insights.refresh');
    Route::put('insights/tercihler', [InsightController::class, 'preferences'])->middleware('throttle:30,1,web-insights-preferences')->name('insights.preferences');
    Route::post('insights/{insight}/okundu', [InsightController::class, 'read'])->whereNumber('insight')->middleware('throttle:60,1,web-insights-read')->name('insights.read');
    Route::post('insights/{insight}/gizle', [InsightController::class, 'dismiss'])->whereNumber('insight')->middleware('throttle:60,1,web-insights-dismiss')->name('insights.dismiss');
    Route::post('insights/{insight}/ertele', [InsightController::class, 'snooze'])->whereNumber('insight')->middleware('throttle:60,1,web-insights-snooze')->name('insights.snooze');
    Route::post('insights/{insight}/geri-al', [InsightController::class, 'restore'])->whereNumber('insight')->middleware('throttle:60,1,web-insights-restore')->name('insights.restore');
    Route::get('financial-health', FinancialHealthController::class)->middleware('throttle:60,1,web-financial-health')->name('financial-health.index');
    Route::get('emergency-fund', [EmergencyFundController::class, 'index'])->middleware('throttle:60,1,web-emergency-fund')->name('emergency-fund.index');
    Route::put('emergency-fund', [EmergencyFundController::class, 'update'])->middleware('throttle:30,1,web-emergency-fund-save')->name('emergency-fund.update');
    Route::post('emergency-fund/hedef', [EmergencyFundController::class, 'goal'])->middleware('throttle:10,1,web-emergency-fund-goal')->name('emergency-fund.goal');
    Route::put('spending-plan', [SpendingPlanController::class, 'update'])->middleware('throttle:30,1,web-spending-plan-save')->name('spending-plan.update');

    // Senaryolar (ADR 0035): her görüntüleme yeni tahmin hesaplar, sınır nakit akışınınkiyle aynı.
    Route::get('net-worth', [NetWorthController::class, 'index'])->middleware('throttle:60,1,web-net-worth')->name('net-worth.index');
    Route::post('net-worth', [NetWorthController::class, 'store'])->middleware(['throttle:30,1,web-net-worth-create', SubmitOnce::class])->name('net-worth.store');
    Route::prefix('net-worth/{item}')->whereNumber(['item', 'value'])->group(function () {
        Route::get('/', [NetWorthController::class, 'show'])->middleware('throttle:60,1,web-net-worth-item')->name('net-worth.show');
        Route::put('/', [NetWorthController::class, 'update'])->middleware('throttle:30,1,web-net-worth-item-edit')->name('net-worth.update');
        Route::delete('/', [NetWorthController::class, 'destroy'])->middleware(['throttle:30,1,web-net-worth-item-edit', ConfirmDeletion::class.':'.NetWorthItem::class])->name('net-worth.destroy');
        Route::post('deger', [NetWorthController::class, 'storeValue'])->middleware('throttle:60,1,web-net-worth-value')->name('net-worth.values.store');
        Route::delete('deger/{value}', [NetWorthController::class, 'destroyValue'])->middleware('throttle:30,1,web-net-worth-value-delete')->name('net-worth.values.destroy');
    });
    Route::get('scenarios', [ScenarioController::class, 'index'])->middleware('throttle:60,1,web-scenarios')->name('scenarios.index');
    Route::post('scenarios', [ScenarioController::class, 'store'])->middleware(['throttle:30,1,web-scenarios-create', SubmitOnce::class])->name('scenarios.store');
    Route::prefix('scenarios/{scenario}')->whereNumber(['scenario', 'change'])->group(function () {
        Route::get('/', [ScenarioController::class, 'show'])->middleware('throttle:60,1,web-scenario')->name('scenarios.show');
        Route::put('/', [ScenarioController::class, 'update'])->middleware('throttle:30,1,web-scenario-edit')->name('scenarios.update');
        Route::delete('/', [ScenarioController::class, 'destroy'])->middleware('throttle:30,1,web-scenario-edit')->name('scenarios.destroy');
        Route::post('kopyala', [ScenarioController::class, 'copy'])->middleware(['throttle:30,1,web-scenario-copy', SubmitOnce::class])->name('scenarios.copy');
        Route::post('degisiklik', [ScenarioController::class, 'storeChange'])->middleware(['throttle:30,1,web-scenario-change-create', SubmitOnce::class])->name('scenarios.changes.store');
        Route::put('degisiklik/{change}', [ScenarioController::class, 'updateChange'])->middleware('throttle:30,1,web-scenario-change-edit')->name('scenarios.changes.update');
        Route::delete('degisiklik/{change}', [ScenarioController::class, 'destroyChange'])->middleware('throttle:30,1,web-scenario-change-edit')->name('scenarios.changes.destroy');
    });

    Route::get('reports', ReportController::class)->middleware('throttle:60,1,web-reports')->name('reports.index');
    Route::get('inflation', [InflationController::class, 'show'])->middleware('throttle:30,1,web-inflation-show')->name('inflation.index');
    Route::put('inflation/kategori/{category}', [InflationController::class, 'updateCategory'])
        ->whereNumber('category')->middleware('throttle:60,1,web-inflation-category')->name('inflation.categories.update');
    Route::post('inflation/butce/{category}', [InflationController::class, 'applyBudget'])
        ->whereNumber('category')->middleware('throttle:20,1,web-inflation-budget')->name('inflation.budgets.apply');
    // Projelerim (ADR 0066)
    Route::get('projects', [ProjectController::class, 'index'])->middleware('throttle:60,1,web-projects')->name('projects.index');
    Route::post('projects', [ProjectController::class, 'store'])->middleware(['throttle:30,1,web-project-create', SubmitOnce::class])->name('projects.store');
    Route::prefix('projects/{project}')->whereNumber('project')->group(function () {
        Route::get('/', [ProjectController::class, 'show'])->middleware('throttle:60,1,web-project')->name('projects.show');
        Route::put('/', [ProjectController::class, 'update'])->middleware('throttle:30,1,web-project-edit')->name('projects.update');
        Route::get('islemler', [ProjectController::class, 'candidates'])->middleware('throttle:60,1,web-project-candidates')->name('projects.candidates');
        Route::post('islemler', [ProjectController::class, 'link'])->middleware('throttle:30,1,web-project-link')->name('projects.link');
        Route::delete('/', [ProjectController::class, 'destroy'])->middleware(['throttle:30,1,web-project-edit', ConfirmDeletion::class.':'.Project::class])->name('projects.destroy');
    });

    Route::get('debts', [DebtController::class, 'index'])->middleware('throttle:60,1,web-debts')->name('debts.index');
    Route::post('debts', [DebtController::class, 'store'])->middleware(['throttle:30,1,web-debt-create', SubmitOnce::class])->name('debts.store');
    Route::get('debts/fazladan', [DebtController::class, 'payoff'])->middleware('throttle:30,1,web-payoff')->name('debts.payoff');
    Route::post('debts/fazladan', [DebtController::class, 'tryPayoff'])->middleware('throttle:30,1,web-payoff-run')->name('debts.payoff.run');
    Route::get('debts/kredi/yeni', [LoanController::class, 'create'])->middleware('throttle:60,1,web-loan-new')->name('loans.create');
    Route::post('debts/kredi', [LoanController::class, 'store'])->middleware(['throttle:20,1,web-loan-create', SubmitOnce::class])->name('loans.store');
    Route::prefix('debts/kredi/{loan}')->whereNumber('loan')->group(function () {
        Route::get('/', [LoanController::class, 'show'])->middleware('throttle:60,1,web-loan')->name('loans.show');
        Route::put('/', [LoanController::class, 'update'])->middleware('throttle:30,1,web-loan-edit')->name('loans.update');
        Route::delete('/', [LoanController::class, 'destroy'])->middleware(['throttle:20,1,web-loan-delete', ConfirmDeletion::class.':'.Loan::class])->name('loans.destroy');
        Route::post('odeme', [LoanController::class, 'pay'])->middleware(['throttle:20,1,web-loan-pay', SubmitOnce::class])->name('loans.pay');
        Route::delete('son-odeme', [LoanController::class, 'undo'])->middleware('throttle:20,1,web-loan-undo')->name('loans.undo');
    });
    Route::prefix('debts/{debt}')->whereNumber(['debt', 'payment'])->group(function () {
        Route::get('/', [DebtController::class, 'show'])->middleware('throttle:60,1,web-debt')->name('debts.show');
        Route::put('/', [DebtController::class, 'update'])->middleware('throttle:30,1,web-debt-edit')->name('debts.update');
        Route::delete('/', [DebtController::class, 'destroy'])->middleware(['throttle:30,1,web-debt-edit', ConfirmDeletion::class.':'.PersonalDebt::class])->name('debts.destroy');
        Route::post('odeme', [DebtController::class, 'pay'])->middleware(['throttle:30,1,web-debt-pay', SubmitOnce::class])->name('debts.pay');
        Route::delete('odeme/{payment}', [DebtController::class, 'destroyPayment'])->middleware('throttle:30,1,web-debt-pay-delete')->name('debts.payments.destroy');
    });
    Route::get('portfolio', [PortfolioController::class, 'index'])->middleware('throttle:60,1,web-portfolio')->name('portfolio.index');
    Route::post('portfolio', [PortfolioController::class, 'store'])->middleware(['throttle:30,1,web-portfolio-create', SubmitOnce::class])->name('portfolio.store');
    Route::prefix('portfolio/{trade}')->whereNumber('trade')->group(function () {
        Route::get('/', [PortfolioController::class, 'edit'])->middleware('throttle:60,1,web-portfolio-trade')->name('portfolio.edit');
        Route::put('/', [PortfolioController::class, 'update'])->middleware('throttle:30,1,web-portfolio-trade-edit')->name('portfolio.update');
        Route::delete('/', [PortfolioController::class, 'destroy'])->middleware('throttle:30,1,web-portfolio-trade-edit')->name('portfolio.destroy');
    });

    Route::get('stocks', [StockController::class, 'index'])->middleware('throttle:60,1,web-stocks')->name('stocks.index');
    Route::post('stocks', [StockController::class, 'store'])->middleware('throttle:30,1,web-stock-create')->name('stocks.store');
    Route::get('stocks/baslangic', [StockController::class, 'start'])->middleware('throttle:60,1,web-stock-start')->name('stocks.start');
    Route::get('stocks/hesapla', [StockController::class, 'calc'])->middleware('throttle:60,1,web-stock-calc')->name('stocks.calc');
    Route::post('stocks/hesapla', [StockController::class, 'runCalc'])->middleware('throttle:60,1,web-stock-calc-run')->name('stocks.calc.run');
    Route::post('stocks/takip', [StockWatchController::class, 'store'])->middleware('throttle:60,1,web-stock-watch')->name('stocks.watch');
    Route::delete('stocks/takip/{watch}', [StockWatchController::class, 'destroy'])->whereNumber('watch')->middleware(['throttle:60,1,web-stock-unwatch', ConfirmDeletion::class.':'.StockWatch::class])->name('stocks.unwatch');
    Route::get('stocks/rehber', [StockController::class, 'guide'])->middleware('throttle:60,1,web-stock-guide')->name('stocks.guide');
    Route::get('stocks/gunler', [StockDayController::class, 'index'])->middleware('throttle:60,1,web-stock-days')->name('stocks.days');
    Route::post('stocks/gunler', [StockDayController::class, 'store'])->middleware('throttle:60,1,web-stock-day-create')->name('stocks.days.store');
    Route::delete('stocks/gunler/{day}', [StockDayController::class, 'destroy'])->whereNumber('day')->middleware(['throttle:60,1,web-stock-day-delete', ConfirmDeletion::class.':'.StockDay::class])->name('stocks.days.destroy');
    Route::get('stocks/kavramlar', [StockController::class, 'terms'])->middleware('throttle:60,1,web-stock-terms')->name('stocks.terms');

    Route::get('rates', [RateController::class, 'index'])->name('rates.index');
    Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
    Route::put('settings', [SettingsController::class, 'update'])->middleware('throttle:20,1,web-settings')->name('settings.update');
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('notifications/okundu', [NotificationController::class, 'readAll'])->middleware('throttle:30,1,web-notifications-read-all')->name('notifications.read-all');
    Route::post('notifications/{id}/okundu', [NotificationController::class, 'read'])
        ->where('id', NotificationController::ID)->middleware('throttle:60,1,web-notifications-read')->name('notifications.read');
    Route::post('notifications/{id}/ac', [NotificationController::class, 'open'])
        ->where('id', NotificationController::ID)->middleware('throttle:60,1,web-notifications-open')->name('notifications.open');
    Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
    Route::middleware(RestrictDemoWeb::class)->group(function () {
        Route::put('profile', [ProfileController::class, 'update'])->middleware('throttle:10,1,web-profile-update')->name('profile.update');
        Route::delete('profile/e-posta', [ProfileController::class, 'cancelEmail'])->middleware('throttle:10,1,web-email-change-cancel')->name('profile.email.cancel');
        Route::put('profile/sifre', [ProfileController::class, 'password'])->middleware('throttle:6,1,web-password-change')->name('profile.password');
        Route::post('profile/fotograf', [ProfileController::class, 'photo'])->middleware('throttle:10,1,web-photo-upload')->name('profile.photo.store');
        Route::delete('profile/fotograf', [ProfileController::class, 'deletePhoto'])->middleware('throttle:10,1,web-photo-delete')->name('profile.photo.destroy');
        Route::post('profile/iki-adim', [ProfileController::class, 'twoFactorBegin'])->middleware('throttle:6,1,web-two-factor-begin')->name('profile.two-factor.begin');
        Route::post('profile/iki-adim/onay', [ProfileController::class, 'twoFactorConfirm'])->middleware('throttle:6,1,web-two-factor-confirm')->name('profile.two-factor.confirm');
        Route::delete('profile/iki-adim/kurulum', [ProfileController::class, 'twoFactorCancelSetup'])->middleware('throttle:10,1,web-two-factor-cancel')->name('profile.two-factor.cancel');
        Route::delete('profile/iki-adim', [ProfileController::class, 'twoFactorDisable'])->middleware('throttle:6,1,web-two-factor-disable')->name('profile.two-factor.disable');
        Route::post('profile/iki-adim/kodlar', [ProfileController::class, 'twoFactorCodes'])->middleware('throttle:6,1,web-two-factor-codes')->name('profile.two-factor.codes');
        Route::post('profile/veriler', [ProfileController::class, 'export'])->middleware('throttle:data-export')->name('profile.export');
        Route::post('profile/silme', [ProfileController::class, 'requestDeletion'])->middleware('throttle:6,1,web-deletion-request')->name('profile.deletion.request');
        Route::delete('profile/silme', [ProfileController::class, 'cancelDeletion'])->middleware('throttle:6,1,web-deletion-cancel')->name('profile.deletion.cancel');
    });
    Route::get('welcome', [WelcomeController::class, 'show'])->name('welcome');
    Route::post('welcome/para-birimi', [WelcomeController::class, 'currency'])->middleware('throttle:20,1,web-welcome-currency')->name('welcome.currency');
    Route::post('welcome/hesap', [WelcomeController::class, 'account'])->middleware('throttle:20,1,web-welcome-account')->name('welcome.account');
    Route::post('welcome/kayit', [WelcomeController::class, 'entry'])->middleware('throttle:20,1,web-welcome-entry')->name('welcome.entry');
    Route::post('welcome/butce', [WelcomeController::class, 'budget'])->middleware('throttle:20,1,web-welcome-budget')->name('welcome.budget');
    Route::get('sms', [SmsController::class, 'index'])->name('sms.index');
    Route::post('sms/oku', [SmsController::class, 'preview'])->middleware('throttle:30,1,web-sms-preview')->name('sms.preview');
    Route::post('sms/kaydet', [SmsController::class, 'commit'])->middleware('throttle:10,1,web-sms-commit')->name('sms.commit');
    Route::delete('sms/bicim/{pattern}', [SmsController::class, 'destroyPattern'])
        ->whereNumber('pattern')->middleware('throttle:30,1,web-sms-pattern-delete')->name('sms.patterns.destroy');
    Route::get('import', [ImportController::class, 'index'])->name('import.index');
    Route::post('import/onizleme', [ImportController::class, 'preview'])->middleware('throttle:30,1,web-imports-preview')->name('import.preview');
    Route::post('import/kaydet', [ImportController::class, 'commit'])->middleware('throttle:10,1,web-imports-commit')->name('import.commit');
    Route::delete('import/taslak', [ImportController::class, 'discard'])->middleware('throttle:30,1,web-imports-discard')->name('import.discard');
    Route::delete('import/sablon/{template}', [ImportController::class, 'destroyTemplate'])
        ->whereNumber('template')->middleware('throttle:30,1,web-import-template-delete')->name('import.templates.destroy');
    Route::get('cards', [CardController::class, 'index'])->name('cards.index');
    Route::get('cards/dene', [InstallmentTrialController::class, 'show'])->middleware('throttle:60,1,web-installment-trial')->name('cards.trial');
    Route::post('cards/dene', [InstallmentTrialController::class, 'store'])->middleware('throttle:60,1,web-installment-trial-run')->name('cards.trial.run');
    Route::get('cards/borc-plani', [CardPayoffController::class, 'show'])->middleware('throttle:60,1,web-card-payoff')->name('cards.payoff');
    Route::post('cards/borc-plani', [CardPayoffController::class, 'store'])->middleware('throttle:60,1,web-card-payoff-run')->name('cards.payoff.run');
    Route::post('cards/borc-plani/izle', [CardPayoffController::class, 'track'])->middleware('throttle:30,1,web-card-payoff-track')->name('cards.payoff.track');
    Route::delete('cards/borc-plani/izle', [CardPayoffController::class, 'untrack'])->middleware('throttle:30,1,web-card-payoff-track')->name('cards.payoff.untrack');
    Route::post('cards/taksit', [CardController::class, 'store'])->middleware(SubmitOnce::class)->name('cards.plans.store');
    Route::prefix('cards/taksit/{plan}')->whereNumber('plan')->group(function () {
        Route::post('kapat', [CardController::class, 'close'])->name('cards.plans.close');
        Route::post('iptal', [CardController::class, 'cancel'])->name('cards.plans.cancel');
        Route::delete('/', [CardController::class, 'destroy'])->name('cards.plans.destroy');
    });

    Route::get('rules', [RuleController::class, 'index'])->name('rules.index');
    Route::post('rules', [RuleController::class, 'store'])->middleware(['throttle:30,1,web-rules-create', SubmitOnce::class])->name('rules.store');
    Route::prefix('rules/{rule}')->whereNumber('rule')->group(function () {
        Route::put('/', [RuleController::class, 'update'])->middleware('throttle:30,1,web-rules-update')->name('rules.update');
        Route::delete('/', [RuleController::class, 'destroy'])->name('rules.destroy');
        Route::post('durum', [RuleController::class, 'toggle'])->middleware('throttle:30,1,web-rules-toggle')->name('rules.toggle');
        Route::get('uygula', [RuleController::class, 'preview'])->middleware('throttle:30,1,web-rules-preview')->name('rules.preview');
        Route::post('uygula', [RuleController::class, 'apply'])->middleware('throttle:10,1,web-rules-apply')->name('rules.apply');
    });
});

// Eşleşmeyen web adresleri de web grubundan geçer: 404 sayfası kullanıcının
// dilinde ve güvenlik başlıklarıyla döner. api/ altı JSON zarfında kalır.
Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '^(?!api(/|$)).*');

// whereNumber yalnızca "rakam mı" diye bakar; 64 bite sığmayan numara PHP'de 500 verirdi. Artık 404.
foreach (Route::getRoutes()->getRoutes() as $route) {
    foreach ($route->wheres as $name => $pattern) {
        if ($pattern === '[0-9]+') {
            $route->where($name, '[0-9]{1,18}');
        }
    }
}
