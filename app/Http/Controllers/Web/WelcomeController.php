<?php

namespace App\Http\Controllers\Web;

use App\Actions\Transactions\CreateTransaction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreAccountForm;
use App\Http\Requests\Web\StoreBudgetForm;
use App\Http\Requests\Web\StoreTransactionForm;
use App\Models\Account;
use App\Models\Budget;
use App\Models\Category;
use App\Models\Transaction;
use App\Services\AccountService;
use App\Services\Budget\BudgetCalendar;
use App\Services\BudgetService;
use App\Services\Contracts\UserServiceInterface;
use App\Support\BusinessDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * İlk kullanım: para birimi → hesap → ilk kayıt → bütçe.
 *
 * Bir adım ancak kaydı gerçekten varsa tamamlanmış sayılır (açık hesap, bir
 * işlem, bu ayın bütçesi); ilerleme tek sorguyla okunur. Para birimi adımı
 * bu oturumda seçildiyse ya da zaten hesap açılmışsa tamamdır. Açılan adım
 * `?adim=` ile seçilebilir (atla bağlantıları), yoksa ilk eksik adımdır.
 * Yazma işleri ilgili sayfaların form istekleri ve servisleriyle yapılır.
 */
class WelcomeController extends Controller
{
    public const STEPS = ['currency', 'account', 'entry', 'budget'];

    public function show(Request $request, BudgetCalendar $calendar): View
    {
        $user = $request->user();
        $month = $calendar->for((int) $user->id)->containing(BusinessDate::today())->month;
        $progress = self::progress((int) $user->id, $request->session()->get('welcome.currency') === true, $month);
        $asked = $request->query('adim');
        $step = is_string($asked) && in_array($asked, self::STEPS, true)
            ? $asked
            : (collect(self::STEPS)->first(fn (string $s) => ! $progress['done'][$s]) ?? 'budget');

        return view('welcome.index', [
            'step' => $step,
            'done' => $progress['done'],
            'accountCount' => $progress['accounts'],
            'currency' => (string) $user->currency,
            'categories' => in_array($step, ['entry', 'budget'], true)
                ? Category::where(fn ($q) => $q->where('user_id', $user->id)->orWhere('is_default', true))->orderBy('name')->get(['id', 'name'])
                : collect(),
            'today' => now()->toDateString(),
            'month' => $month,
        ]);
    }

    public function currency(Request $request, UserServiceInterface $users): RedirectResponse
    {
        $data = $request->validate(['currency' => ['required', Rule::in(['TRY', 'USD', 'EUR'])]]);
        $users->updateSettings((int) $request->user()->id, ['currency' => $data['currency']]);
        $request->session()->put('welcome.currency', true);

        return self::next('currency');
    }

    public function account(StoreAccountForm $request, AccountService $accounts): RedirectResponse
    {
        $accounts->create((int) $request->user()->id, $request->validated());

        return self::next('account');
    }

    public function entry(StoreTransactionForm $request, CreateTransaction $create): RedirectResponse
    {
        $create->handle((int) $request->user()->id, $request->transactionData());

        return self::next('entry');
    }

    public function budget(StoreBudgetForm $request, BudgetService $budgets): RedirectResponse
    {
        try {
            $budgets->createBudget($request->validatedWithMonth());
        } catch (UniqueConstraintViolationException) {
            return back()->withInput()->withErrors(['category_id' => __('web.budgets.duplicate')]);
        }

        return self::next('budget');
    }

    /**
     * Adımların durumu tek sorguda: açık hesap sayısı, bir işlemin ve bu ayın
     * bir bütçesinin kimliği (yoksa null). Sayım yerine LIMIT 1: işlem sayısı
     * büyük kullanıcıda da sorgu sabit sürer.
     *
     * @return array{accounts: int, done: array<string, bool>}
     */
    public static function progress(int $userId, bool $currencyChosen, ?string $month = null): array
    {
        $row = DB::query()
            ->selectSub(Account::query()->where('user_id', $userId)->whereNull('archived_at')->selectRaw('count(*)'), 'accounts')
            ->selectSub(Transaction::query()->where('user_id', $userId)->select('id')->limit(1), 'entry')
            ->selectSub(Budget::query()->where('user_id', $userId)->where('month', ($month ?? BusinessDate::today()->format('Y-m')).'-01')->select('id')->limit(1), 'budget')
            ->first();

        $accounts = (int) ($row->accounts ?? 0);

        return [
            'accounts' => $accounts,
            'done' => [
                'currency' => $currencyChosen || $accounts > 0,
                'account' => $accounts > 0,
                'entry' => ($row->entry ?? null) !== null,
                'budget' => ($row->budget ?? null) !== null,
            ],
        ];
    }

    private static function next(string $step): RedirectResponse
    {
        $index = array_search($step, self::STEPS, true);
        if ($index === false || $index === count(self::STEPS) - 1) {
            return redirect()->route('dashboard')->with('status', __('onboarding.finished'));
        }

        return redirect()->route('welcome', ['adim' => self::STEPS[$index + 1]]);
    }
}
