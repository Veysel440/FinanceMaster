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
        return $this->system($userId, Category::LOAN_INTEREST, 'debts.loan.interestCategory');
    }

    /** Vadeli hesap getirisinin kategorisi (ADR 0096). */
    public function depositInterest(int $userId): Category
    {
        return $this->system($userId, Category::DEPOSIT_INTEREST, 'deposit.entry.category');
    }

    /** Hesaptan verilen zekât, fitre ve sadakanın kategorisi (ADR 0103). */
    public function zakat(int $userId): Category
    {
        return $this->system($userId, Category::ZAKAT, 'zakat.category');
    }

    private function system(int $userId, string $key, string $name): Category
    {
        $own = Category::where('user_id', $userId);
        $category = (clone $own)->where('system_key', $key)->first();
        if ($category !== null) {
            return $category;
        }

        $names = [__($name, locale: 'tr'), __($name, locale: 'en')];
        $named = (clone $own)->whereNull('system_key')->whereIn('name', $names)
            ->withExists('loans')->orderByDesc('loans_exists')->orderBy('id')->first();
        if ($named !== null) {
            $named->update(['system_key' => $key]);

            return $named;
        }

        return Category::createOrFirst(['user_id' => $userId, 'system_key' => $key], ['name' => __($name)]);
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
