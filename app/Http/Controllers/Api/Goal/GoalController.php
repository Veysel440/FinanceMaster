<?php

namespace App\Http\Controllers\Api\Goal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Goal\StoreGoalRequest;
use App\Http\Requests\Goal\UpdateGoalRequest;
use App\Http\Resources\Goal\GoalResource;
use App\Services\GoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class GoalController extends Controller
{
    public function __construct(
        protected GoalService $goalService
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data'    => GoalResource::collection($this->goalService->getUserGoals()),
        ]);
    }

    public function store(StoreGoalRequest $request): JsonResponse
    {
        $goal = $this->goalService->createGoal($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Hedef başarıyla eklendi.',
            'data'    => new GoalResource($goal),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (!$goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('view', $goal);

        return response()->json(['success' => true, 'data' => new GoalResource($goal)]);
    }

    public function update(UpdateGoalRequest $request, int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (!$goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $this->goalService->updateGoal($goal, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'Hedef başarıyla güncellendi.',
            'data'    => new GoalResource($goal),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (!$goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('delete', $goal);

        $this->goalService->deleteGoal($goal);

        return response()->json(['success' => true, 'message' => 'Hedef başarıyla silindi.']);
    }
}
