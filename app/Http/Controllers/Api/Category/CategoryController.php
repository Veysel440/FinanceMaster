<?php

namespace App\Http\Controllers\Api\Category;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\SuggestCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Http\Resources\Category\CategoryResource;
use App\Http\Resources\Category\CategorySuggestionResource;
use App\Models\Account;
use App\Models\Project;
use App\Services\Categorization\CategorySuggester;
use App\Services\Categorization\CategoryUsage;
use App\Services\CategoryService;
use App\Services\Rules\TransactionRules;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class CategoryController extends Controller
{
    public function __construct(
        protected CategoryService $categoryService
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'data' => CategoryResource::collection($this->categoryService->getUserCategories()),
        ]);
    }

    /** Kayıtlarca kullanılan, bu yüzden silinemeyen kendi kategorileri. Hazır kategoriler listelenmez. */
    public function usage(CategoryUsage $usage): JsonResponse
    {
        $own = $this->categoryService->getUserCategories()->where('is_default', false)->pluck('id')->map(fn ($id) => (int) $id)->values()->all();

        return response()->json([
            /** @var list<int> */
            'data' => array_keys($usage->inUse($own)),
        ]);
    }

    /**
     * Açıklamaya göre kategori önerisi. Önce kullanıcının kuralları (hesap ve
     * tutar verilirse onlara bağlı kurallar da), kural uymazsa aynı ya da
     * benzer açıklamaya en son verilen kategori. Yazarken çağrılır.
     */
    public function suggest(SuggestCategoryRequest $request, CategorySuggester $suggester, TransactionRules $rules): JsonResponse
    {
        $userId = $request->user()->id;
        $description = (string) $request->input('description');
        $type = $request->input('type');

        // Başkasının hesabı verilirse yok sayılır; varlığı sızdırılmaz.
        $account = $request->filled('account_id')
            ? Account::whereKey($request->integer('account_id'))->where('user_id', $userId)->first()
            : null;
        $amount = $account !== null && $request->filled('amount')
            ? Money::of((string) $request->input('amount'), Currency::from($account->currency))
            : null;

        $rule = $rules->forUser($userId)->match($description, $type, $account?->id, $amount);
        $match = $rule !== null
            ? ['category_id' => $rule->category_id, 'match' => 'rule', 'rule_id' => (int) $rule->id, 'rename_to' => $rule->rename_to, 'project_id' => Project::idFor($rule->project, BusinessDate::todayString())]
            : $suggester->history($userId)->match($description, $type);

        return response()->json(['data' => new CategorySuggestionResource($match)]);
    }

    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = $this->categoryService->createCategory($request->validated());

        return response()->json([
            'message' => __('Kategori başarıyla eklendi.'),
            'data' => new CategoryResource($category),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (! $category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('view', $category);

        return response()->json(['data' => new CategoryResource($category)]);
    }

    public function update(UpdateCategoryRequest $request, int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (! $category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('update', $category);

        $this->categoryService->updateCategory($category, $request->validated());

        return response()->json([
            'message' => __('Kategori güncellendi.'),
            'data' => new CategoryResource($category),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $category = $this->categoryService->getCategory($id);
        if (! $category) {
            return $this->notFound('Kategori bulunamadı.');
        }
        Gate::authorize('delete', $category);

        if ($this->categoryService->hasTransactions($category)) {
            return response()->json([
                'message' => __('web.categories.inUse', ['name' => $category->name]),
                'code' => 'category_in_use',
            ], 409);
        }

        $this->categoryService->deleteCategory($category);

        return response()->json(['message' => __('Kategori silindi.')]);
    }
}
