<?php

namespace App\Interface;

use App\Models\Category;
use Illuminate\Database\Eloquent\Collection;

interface CategoryRepositoryInterface
{
    public function getByUserId(int $userId, bool $includeDefault = true): Collection;

    public function create(array $data): Category;

    /** Kullanıcının kendi kategorisi veya varsayılan kategori; aksi halde null. */
    public function findAccessible(int $userId, int $id): ?Category;

    public function update(Category $category, array $data): bool;

    public function delete(Category $category): bool;

    public function hasTransactions(Category $category): bool;
}
