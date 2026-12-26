<?php

namespace App\Services;

use App\Interface\CategoryRepositoryInterface;
use App\Models\Category;
use Illuminate\Support\Facades\Auth;

class CategoryService
{
    public function __construct(
        protected CategoryRepositoryInterface $categoryRepository
    ) {}

    public function getUserCategories(bool $includeDefault = true)
    {
        return $this->categoryRepository->getByUserId(Auth::id(), $includeDefault);
    }

    public function createCategory(array $data): Category
    {
        $data['user_id'] = Auth::id();

        return $this->categoryRepository->create($data);
    }

    public function loanInterest(int $userId): Category
    {
        return $this->system($userId, Category::LOAN_INTEREST, 'debts.loan.interestCategory', 'loans');
    }

    public function dividend(int $userId): Category
    {
        return $this->system($userId, Category::DIVIDEND, 'stocks.dividend.category', 'transactions');
    }

    /**
     * Uygulamanın kendi yazdığı kayıtların kategorisi. Sabit anahtarla bulunur; anahtarsız
     * eski kayıtta iki dildeki adıyla aranıp işaretlenir (önce kullanılmış olan), yoksa açılır.
     *
     * @param  'loans'|'transactions'  $usedBy
     */
    private function system(int $userId, string $key, string $label, string $usedBy): Category
    {
        $own = Category::where('user_id', $userId);
        $category = (clone $own)->where('system_key', $key)->first();
        if ($category !== null) {
            return $category;
        }

        $named = (clone $own)->whereNull('system_key')->whereIn('name', [__($label, locale: 'tr'), __($label, locale: 'en')])
            ->withExists([$usedBy.' as used'])->orderByDesc('used')->orderBy('id')->first();
        if ($named !== null) {
            $named->update(['system_key' => $key]);

            return $named;
        }

        return Category::createOrFirst(['user_id' => $userId, 'system_key' => $key], ['name' => __($label)]);
    }

    /** Kullanıcının kendi kategorisi veya varsayılan kategori. */
    public function getCategory(int $id): ?Category
    {
        return $this->categoryRepository->findAccessible(Auth::id(), $id);
    }

    public function updateCategory(Category $category, array $data): bool
    {
        return $this->categoryRepository->update($category, $data);
    }

    public function hasTransactions(Category $category): bool
    {
        return $this->categoryRepository->hasTransactions($category);
    }

    public function deleteCategory(Category $category): bool
    {
        return $this->categoryRepository->delete($category);
    }
}
