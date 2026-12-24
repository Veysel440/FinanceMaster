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

    /**
     * Kredi faizinin kategorisi. Sabit anahtarla bulunur; anahtarsız eski kayıtta
     * iki dildeki adıyla aranıp işaretlenir (önce bir kredinin kullandığı), yoksa açılır.
     */
    public function loanInterest(int $userId): Category
    {
        $own = Category::where('user_id', $userId);
        $category = (clone $own)->where('system_key', Category::LOAN_INTEREST)->first();
        if ($category !== null) {
            return $category;
        }

        $names = [__('debts.loan.interestCategory', locale: 'tr'), __('debts.loan.interestCategory', locale: 'en')];
        $named = (clone $own)->whereNull('system_key')->whereIn('name', $names)
            ->withExists('loans')->orderByDesc('loans_exists')->orderBy('id')->first();
        if ($named !== null) {
            $named->update(['system_key' => Category::LOAN_INTEREST]);

            return $named;
        }

        return Category::createOrFirst(['user_id' => $userId, 'system_key' => Category::LOAN_INTEREST], ['name' => __('debts.loan.interestCategory')]);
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
