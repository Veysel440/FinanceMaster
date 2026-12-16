<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\AuditLog\AuditLogController;
use App\Http\Controllers\Api\Auth\ApiAuthController;
use App\Http\Controllers\Api\Auth\PasswordResetController;
use App\Http\Controllers\Api\Auth\TwoFactorController;
use App\Http\Controllers\Api\Budget\BudgetController;
use App\Http\Controllers\Api\Card\CardController;
use App\Http\Controllers\Api\Category\CategoryController;
use App\Http\Controllers\Api\Goal\GoalController;
use App\Http\Controllers\Api\Import\ImportController;
use App\Http\Controllers\Api\Import\ImportTemplateController;
use App\Http\Controllers\Api\Inflation\InflationController;
use App\Http\Controllers\Api\Notification\NotificationController;
use App\Http\Controllers\Api\Planning\PlanningController;
use App\Http\Controllers\Api\Recurring\RecurringRuleController;
use App\Http\Controllers\Api\Report\ReportController;
use App\Http\Controllers\Api\Rule\TransactionRuleController;
use App\Http\Controllers\Api\Sms\SmsController;
use App\Http\Controllers\Api\Transaction\TransactionController;
use App\Http\Controllers\Api\Transaction\TransactionExportController;
use App\Http\Controllers\Api\Transfer\TransferController;
use App\Http\Controllers\Api\User\AccountDataController;
use App\Http\Controllers\Api\User\UserController;
use App\Http\Middleware\EnsureIdempotency;
use App\Http\Middleware\RequireIdempotencyKey;
use App\Http\Middleware\RestrictDemoAccount;
use App\Http\Middleware\SetUserLocale;
use Illuminate\Support\Facades\Route;

Route::post('login', [ApiAuthController::class, 'login'])
    ->middleware('throttle:login');

// Girişin ikinci adımı (iki adımlı doğrulama açık hesaplar).
Route::post('two-factor-challenge', [ApiAuthController::class, 'twoFactorChallenge'])
    ->middleware('throttle:two-factor');

// Şifremi unuttum: yanıt adresin kayıtlı olup olmadığını söylemez.
Route::post('forgot-password', [PasswordResetController::class, 'forgot'])
    ->middleware('throttle:forgot-password');
Route::post('reset-password', [PasswordResetController::class, 'reset'])
    ->middleware('throttle:reset-password');

Route::get('registration', [ApiAuthController::class, 'registrationStatus'])->middleware('throttle:30,1,registration-status');
Route::post('register', [ApiAuthController::class, 'register'])
    ->middleware('throttle:10,1,register');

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
        Route::post('transfers', [TransferController::class, 'store'])->name('api.transfers.store');
        Route::post('accounts', [AccountController::class, 'store'])->name('api.accounts.store');
        Route::post('recurring-rules', [RecurringRuleController::class, 'store'])->name('api.recurring-rules.store');
        // Her istek 200 günlük kayıtları tarar: ayrı, dar bir sınır.
        Route::post('recurring-rules/suggestions/{key}/accept', [RecurringRuleController::class, 'accept'])
            ->where('key', '[0-9a-f]{16}')->middleware('throttle:20,1,recurring-suggestion-accept')->name('api.recurring-rules.suggestions.accept');
        Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:10,1,imports')->name('api.imports.store');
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
    Route::apiResource('transactions', TransactionController::class)->names('api.transactions')->except('store');
    Route::apiResource('accounts', AccountController::class)->names('api.accounts')->except('store');
    Route::post('accounts/{id}/restore', [AccountController::class, 'restore'])->whereNumber('id')->name('api.accounts.restore');
    Route::apiResource('transfers', TransferController::class)->names('api.transfers')->only(['index', 'destroy']);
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
    Route::apiResource('categories', CategoryController::class)->names('api.categories');
    Route::apiResource('budgets', BudgetController::class)->names('api.budgets');
    Route::apiResource('goals', GoalController::class)->names('api.goals');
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

    Route::get('calendar', [PlanningController::class, 'calendar']);
    Route::get('cashflow/forecast', [PlanningController::class, 'forecast']);

    Route::prefix('reports')->group(function () {
        Route::get('summary', [ReportController::class, 'summary']);
        Route::get('category-breakdown', [ReportController::class, 'categoryBreakdown']);
        Route::get('trend', [ReportController::class, 'trend']);
        Route::get('daily', [ReportController::class, 'daily']);
    });

    Route::get('notifications', [NotificationController::class, 'index']);
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::post('notifications/{id}/read', [NotificationController::class, 'markAsRead']);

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
