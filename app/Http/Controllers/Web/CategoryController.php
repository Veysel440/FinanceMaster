<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Category\StoreCategoryRequest;
use App\Http\Requests\Category\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Categorization\CategoryUsage;
use App\Services\CategoryService;
use Collator;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Kategoriler: kendi kategorilerini ekle, yeniden adlandır, kullanılmayanı sil.
 * Doğrulama ve yetki API ile aynıdır (FormRequest'ler, CategoryPolicy).
 */
class CategoryController extends Controller
{
    public function __construct(private CategoryService $categories) {}

    public function index(Request $request, CategoryUsage $usage): View
    {
        $all = $this->categories->getUserCategories();
        $collator = new Collator(app()->getLocale());
        $sort = fn ($list) => $list->sort(fn (Category $a, Category $b) => $collator->compare($a->name, $b->name))->values();

        $own = $sort($all->where('is_default', false));
        $editing = $request->integer('duzenle');

        return view('categories.index', [
            'own' => $own,
            'defaults' => $sort($all->where('is_default', true)),
            'inUse' => $usage->inUse($own->pluck('id')->map(fn ($id) => (int) $id)->all()),
            'editing' => $own->firstWhere('id', $editing),
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $this->categories->createCategory($request->validated());

        return redirect()->route('categories.index')->with('status', __('categories.toast.created'));
    }

    public function update(UpdateCategoryRequest $request, int $category): RedirectResponse
    {
        $model = $this->find($category);
        Gate::authorize('update', $model);

        $this->categories->updateCategory($model, $request->validated());

        return redirect()->route('categories.index')->with('status', __('categories.toast.updated'));
    }

    public function destroy(int $category): RedirectResponse
    {
        $model = $this->find($category);
        Gate::authorize('delete', $model);

        $inUse = redirect()->route('categories.index')->withErrors(['category' => __('web.categories.inUse', ['name' => $model->name])]);
        if ($this->categories->hasTransactions($model)) {
            return $inUse;
        }

        try {
            $this->categories->deleteCategory($model);
        } catch (QueryException $e) {
            // Denetimle silme arasında kayıt eklendiyse yabancı anahtar silmeyi reddeder.
            if (($e->errorInfo[0] ?? null) === '23000') {
                return $inUse;
            }
            throw $e;
        }

        return redirect()->route('categories.index')->with('status', __('categories.toast.deleted'));
    }

    private function find(int $id): Category
    {
        return $this->categories->getCategory($id) ?? abort(404);
    }
}
