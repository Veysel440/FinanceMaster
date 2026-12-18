<?php

namespace App\Repositories;

use App\Interface\CategoryRepositoryInterface;
use App\Models\Budget;
use App\Models\Category;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\RecurringRule;
use App\Models\TransactionRule;
use App\Models\TransactionSplit;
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
        // Bütçe, tekrarlayan kural, taksit planı ve kategori kuralı da
        // kategoriyi kullanır; silinirse yetim kalırlardı (veritabanı da reddeder,
        // ama 500 olarak).
        return $category->transactions()->exists()
            || Budget::where('category_id', $category->id)->exists()
            || RecurringRule::where('category_id', $category->id)->exists()
            || InstallmentPlan::where('category_id', $category->id)->exists()
            || Loan::where('category_id', $category->id)->exists()
            || TransactionSplit::where('category_id', $category->id)->exists()
            || TransactionRule::where('category_id', $category->id)->exists();
    }
}
