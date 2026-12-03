<?php

namespace App\Http\Controllers\Api\Budget;

use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Budget\UpdateBudgetRequest;
use App\Http\Resources\Budget\BudgetResource;
use App\Models\Budget;
use App\Services\BudgetService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class BudgetController extends Controller
{
    public function __construct(
        protected BudgetService $budgetService
    ) {}

    public function index(): JsonResponse
    {
        $budgets = $this->budgetService->getUserBudgets()->each(
            fn (Budget $budget) => $budget->status = $this->budgetService->statusFor($budget)
        );

        return response()->json([
            'success' => true,
            'data'    => BudgetResource::collection($budgets),
        ]);
    }

    public function store(StoreBudgetRequest $request): JsonResponse
    {
        $budget = $this->budgetService->createBudget($request->validatedWithMonth());
        $budget->load('category');
        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json([
            'success' => true,
            'message' => 'Bütçe başarıyla eklendi.',
            'data'    => new BudgetResource($budget),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (!$budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('view', $budget);

        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json(['success' => true, 'data' => new BudgetResource($budget)]);
    }

    public function update(UpdateBudgetRequest $request, int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (!$budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('update', $budget);

        $this->budgetService->updateBudget($budget, $request->validatedWithMonth());
        $budget->load('category');
        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json([
            'success' => true,
            'message' => 'Bütçe güncellendi.',
            'data'    => new BudgetResource($budget),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (!$budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('delete', $budget);

        $this->budgetService->deleteBudget($budget);

        return response()->json(['success' => true, 'message' => 'Bütçe silindi.']);
    }
}
