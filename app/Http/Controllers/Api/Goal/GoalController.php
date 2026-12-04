<?php

namespace App\Http\Controllers\Api\Goal;

use App\Actions\Goals\RecordGoalContribution;
use App\Http\Controllers\Controller;
use App\Http\Requests\Goal\StoreGoalContributionRequest;
use App\Http\Requests\Goal\StoreGoalRequest;
use App\Http\Requests\Goal\UpdateGoalRequest;
use App\Http\Resources\Goal\GoalContributionResource;
use App\Http\Resources\Goal\GoalResource;
use App\Models\GoalContribution;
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
            'data' => GoalResource::collection($this->goalService->getUserGoals()),
        ]);
    }

    public function store(StoreGoalRequest $request): JsonResponse
    {
        $goal = $this->goalService->createGoal($request->validated());

        return response()->json([
            'message' => 'Hedef başarıyla eklendi.',
            'data' => new GoalResource($goal),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('view', $goal);

        return response()->json(['data' => new GoalResource($goal)]);
    }

    public function update(UpdateGoalRequest $request, int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $this->goalService->updateGoal($goal, $request->validated());

        return response()->json([
            'message' => 'Hedef başarıyla güncellendi.',
            'data' => new GoalResource($goal),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('delete', $goal);

        $this->goalService->deleteGoal($goal);

        return response()->json(['message' => 'Hedef başarıyla silindi.']);
    }

    /** Hedefin katkıları, en yeniden eskiye. */
    public function contributions(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('view', $goal);

        $items = $goal->contributions()->latest('date')->latest('id')->get();

        return response()->json(['data' => GoalContributionResource::collection($items)]);
    }

    /**
     * Hedefe katkı ekler (artı tutar) ya da hedeften geri alır (eksi tutar).
     * Hesap bakiyesini değiştirmez. Biriken tutar eksiye düşecekse 422.
     * Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir.
     */
    public function addContribution(StoreGoalContributionRequest $request, int $id, RecordGoalContribution $record): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $contribution = $record->add($goal, $request->validated());

        return response()->json([
            'message' => 'Katkı eklendi.',
            'data' => new GoalContributionResource($contribution),
            'goal' => new GoalResource($goal->refresh()),
        ], 201);
    }

    /** Katkıyı siler; biriken tutar eksiye düşecekse 422. */
    public function removeContribution(int $id, int $contributionId, RecordGoalContribution $record): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        $contribution = $goal ? GoalContribution::where('goal_id', $goal->id)->find($contributionId) : null;
        if (! $goal || ! $contribution) {
            return $this->notFound('Katkı bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $record->remove($contribution);

        return response()->json([
            'message' => 'Katkı silindi.',
            'goal' => new GoalResource($goal->refresh()),
        ]);
    }
}
