<?php

namespace App\Repositories;

use App\Interface\CategoryRepositoryInterface;
use App\Models\Category;
use App\Models\RecurringRule;
use Illuminate\Database\Eloquent\Collection;

class CategoryRepository implements CategoryRepositoryInterface
{
    public function getByUserId(int $userId, bool $includeDefault = true): Collection
    {
        return Category::query()
            ->where(function ($q) use ($userId, $includeDefault) {
                $q->where('user_id', $userId);
                if ($includeDefault) {
                    $q->orWhere('is_default', true);
                }
            })
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();
    }

    public function create(array $data): Category
    {
        return Category::create($data);
    }

    public function findAccessible(int $userId, int $id): ?Category
    {
        return Category::where(function ($q) use ($userId) {
            $q->where('user_id', $userId)->orWhere('is_default', true);
        })->find($id);
    }

    public function update(Category $category, array $data): bool
    {
        return $category->update($data);
    }

    public function delete(Category $category): bool
    {
        return (bool) $category->delete();
    }

    public function hasTransactions(Category $category): bool
    {
        // Tekrarlayan kural da kategoriyi kullanır; silinirse kural yetim kalırdı.
        return $category->transactions()->exists()
            || RecurringRule::where('category_id', $category->id)->exists();
    }
}
