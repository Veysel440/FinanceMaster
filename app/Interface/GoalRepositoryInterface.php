<?php

namespace App\Interface;

use App\Models\Goal;
use Illuminate\Database\Eloquent\Collection;

interface GoalRepositoryInterface
{
    public function getByUserId(int $userId): Collection;

    public function create(array $data): Goal;

    /** Yalnızca kullanıcının kendi hedefini döner; başkasınınki için null. */
    public function findForUser(int $userId, int $id): ?Goal;

    public function update(Goal $goal, array $data): bool;

    public function delete(Goal $goal): bool;
}
