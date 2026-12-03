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
