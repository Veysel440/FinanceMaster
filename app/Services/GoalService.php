<?php

namespace App\Services;

use App\Interface\GoalRepositoryInterface;
use App\Models\Goal;
use Illuminate\Support\Facades\Auth;

class GoalService
{
    public function __construct(
        protected GoalRepositoryInterface $goalRepository
    ) {}

    public function getUserGoals()
    {
        return $this->goalRepository->getByUserId(Auth::id());
    }

    public function createGoal(array $data): Goal
    {
        $data['user_id'] = Auth::id();
        $data['current_amount'] = $data['current_amount'] ?? 0;

        return $this->goalRepository->create($data);
    }

    public function getGoal(int $id): ?Goal
    {
        return $this->goalRepository->findForUser(Auth::id(), $id);
    }

    public function updateGoal(Goal $goal, array $data): bool
    {
        $data['current_amount'] = $data['current_amount'] ?? 0;

        return $this->goalRepository->update($goal, $data);
    }

    public function deleteGoal(Goal $goal): bool
    {
        return $this->goalRepository->delete($goal);
    }
}
