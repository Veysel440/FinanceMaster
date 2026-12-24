<?php

namespace App\Http\Controllers\Web;

use App\Domain\Expense\ExpenseClass;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\SaveExpenseClassesForm;
use App\Services\Categorization\ExpenseClasses;
use App\Services\CategoryService;
use App\Services\Insights\SpendingProfile;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Gider sınıfları (ADR 0058): kategorilerin sınıfı, toplamlar ve kaydetmeden
 * önce geçmiş işlemlerde önizleme. Geçmiş tutarlar hiçbir adımda değişmez.
 */
class ExpenseClassController extends Controller
{
    public function __construct(private ExpenseClasses $classes, private SpendingProfile $profile, private CategoryService $categories) {}

    public function show(Request $request): View
    {
        return $this->page($request, null);
    }

    /** Seçimleri kaydetmeden geçmiş işlemlere uygular; "öneriler" boş kategorileri öneriyle doldurur. */
    public function preview(SaveExpenseClassesForm $request): View
    {
        return $this->page($request, $request->classes());
    }

    public function update(SaveExpenseClassesForm $request): RedirectResponse
    {
        $this->classes->save((int) $request->user()->id, $request->classes());

        return redirect()->route('expense-classes.index')->with('status', __('expenses.saved'));
    }

    /** @param  array<int, string|null>|null  $draft */
    private function page(Request $request, ?array $draft): View
    {
        $userId = (int) $request->user()->id;
        $currency = (string) ($request->user()->currency ?: 'TRY');
        $categories = $this->categories->getUserCategories();
        $chosen = $this->classes->chosen($userId);
        if ($draft !== null) {
            if ($request->boolean('oneriler')) {
                foreach ($categories as $category) {
                    $draft[$category->id] = ($draft[$category->id] ?? null) ?? ExpenseClasses::suggest($category->name)?->value;
                }
            }
            $chosen = array_filter($draft, fn (?string $class) => $class !== null);
        }

        // Son bir yıl ve ondan önceki yıl.
        $today = BusinessDate::today();
        $start = $today->subYear()->addDay();
        $window = ['start' => $start, 'end' => $today, 'prevStart' => $start->subYear(), 'prevEnd' => $start->subDay()];
        $compared = $this->profile->compare($userId, $currency, $window, $chosen);
        $spent = $compared['current']['categories'];

        return view('expense-classes.index', [
            'currency' => $currency,
            'window' => $window,
            'now' => $compared['current'],
            'groups' => SpendingProfile::groups($compared),
            'classes' => ExpenseClass::cases(),
            'chosen' => $chosen,
            'preview' => $draft !== null,
            'categories' => $categories->sortBy([fn ($a, $b) => ($spent[$b->id] ?? 0) <=> ($spent[$a->id] ?? 0), fn ($a, $b) => strcoll($a->name, $b->name)])->values(),
            'suggestions' => $categories->mapWithKeys(fn ($c) => [$c->id => ExpenseClasses::suggest($c->name)?->value])->all(),
        ]);
    }
}
