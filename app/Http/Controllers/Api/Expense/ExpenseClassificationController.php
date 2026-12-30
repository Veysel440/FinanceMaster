<?php

namespace App\Http\Controllers\Api\Expense;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\SaveClassificationsRequest;
use App\Http\Requests\Expense\UpdateClassificationRequest;
use App\Http\Resources\Expense\ExpenseClassificationResource;
use App\Services\Categorization\ExpenseClasses;
use App\Services\CategoryService;
use App\Services\Insights\PeriodReport;
use App\Services\Insights\SpendingProfile;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Gider sınıflandırması (ADR 0058). */
class ExpenseClassificationController extends Controller
{
    /**
     * Ana para birimindeki giderlerin zorunlu/isteğe bağlı ve sabit/değişken
     * toplamları, önceki eşit dönemle kıyası ve kategorilerin sınıfları.
     * Sınıf verilmemiş gider `unclassified` altındadır; `suggested` yalnızca öneridir.
     */
    public function index(Request $request, SpendingProfile $profile, ExpenseClasses $classes, CategoryService $categories): JsonResponse
    {
        /** @var array{period?: string} $input */
        $input = $request->validate([
            /** Dönem: bu hafta, bu ay (varsayılan), bu yıl ya da son bir yıl (last_year); bugüne kadar. */
            'period' => ['nullable', 'in:week,month,year,last_year'],
        ]);
        $user = $request->user();
        $currency = (string) ($user->currency ?: 'TRY');
        $window = PeriodReport::window($input['period'] ?? 'month', BusinessDate::today());
        $chosen = $classes->chosen($user->id);

        return response()->json(['data' => new ExpenseClassificationResource([
            'currency' => $currency,
            'window' => $window,
            'compared' => $profile->compare($user->id, $currency, $window, $chosen),
            'chosen' => $chosen,
            'categories' => $categories->getUserCategories(),
        ])]);
    }

    /**
     * Birden çok kategorinin sınıfını tek seferde yazar; gönderilmeyen kategori
     * değişmez. Kullanıcının göremediği bir kategori varsa hiçbiri yazılmaz (422).
     */
    public function save(SaveClassificationsRequest $request, ExpenseClasses $classes): JsonResponse
    {
        $classes->save((int) $request->user()->id, array_column($request->validated('classes'), 'expense_class', 'category_id'));

        return response()->json(['message' => __('expenses.saved')]);
    }

    /**
     * Kategorinin gider sınıfını seçer; yalnızca bu kullanıcıyı etkiler, geçmiş
     * tutarlar değişmez. `expense_class: null` seçimi siler.
     */
    public function update(UpdateClassificationRequest $request, int $category, ExpenseClasses $classes, CategoryService $categories): JsonResponse
    {
        $model = $categories->getCategory($category);
        if ($model === null) {
            return $this->notFound('Kategori bulunamadı.');
        }
        $class = $request->validated('expense_class');
        $classes->save((int) $request->user()->id, [$model->id => $class]);

        return response()->json(['data' => [
            'category_id' => (int) $model->id,
            /** @var 'mandatory_fixed'|'mandatory_variable'|'optional_fixed'|'optional_variable'|null */
            'expense_class' => $class,
        ]]);
    }
}
