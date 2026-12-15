<?php

namespace App\Repositories;

use App\Interface\GoalRepositoryInterface;
use App\Models\Goal;
use Illuminate\Database\Eloquent\Collection;

class GoalRepository implements GoalRepositoryInterface
{
    public function getByUserId(int $userId, bool $includeArchived = false): Collection
    {
        return Goal::where('user_id', $userId)
            ->when(! $includeArchived, fn ($q) => $q->active())
            ->with('autosave')
            ->withSum(['contributions as recent_contributions_minor' => fn ($q) => $q->recent()], 'amount_minor')
            ->orderByRaw('archived_at IS NOT NULL')
            ->orderBy('end_date')
            ->get();
    }

    public function create(array $data): Goal
    {
        return Goal::create($data);
    }

    public function findForUser(int $userId, int $id): ?Goal
    {
        return Goal::where('user_id', $userId)->find($id);
    }

    public function update(Goal $goal, array $data): bool
    {
        return $goal->update($data);
    }

    public function delete(Goal $goal): bool
    {
        return (bool) $goal->delete();
    }
}
