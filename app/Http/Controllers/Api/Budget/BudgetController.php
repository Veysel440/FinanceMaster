<?php

namespace App\Http\Controllers\Api\Budget;

use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\CopyBudgetsRequest;
use App\Http\Requests\Budget\StoreBudgetRequest;
use App\Http\Requests\Budget\UpdateBudgetRequest;
use App\Http\Resources\Budget\BudgetResource;
use App\Services\BudgetService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class BudgetController extends Controller
{
    public function __construct(
        protected BudgetService $budgetService
    ) {}

    public function index(): JsonResponse
    {
        $budgets = $this->budgetService->withStatuses($this->budgetService->getUserBudgets());

        return response()->json([
            'data' => BudgetResource::collection($budgets),
        ]);
    }

    public function store(StoreBudgetRequest $request): JsonResponse
    {
        $budget = $this->budgetService->createBudget($request->validatedWithMonth());
        $budget->load('category');
        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json([
            'message' => __('Bütçe başarıyla eklendi.'),
            'data' => new BudgetResource($budget),
        ], 201);
    }

    /**
     * Önceki dönemin bütçelerini `month` dönemine kopyalar. O dönemde bütçesi olan
     * kategori atlanır; bu yüzden tekrarı güvenlidir ve 0 döner.
     */
    public function copy(CopyBudgetsRequest $request): JsonResponse
    {
        $month = CarbonImmutable::parse($request->validated('month').'-01');
        $count = $this->budgetService->copyMonth((int) $request->user()->id, $month->subMonth()->toDateString(), $month->toDateString());

        return response()->json([
            'message' => trans_choice('web.budgets.copied', $count, ['count' => $count]),
            'data' => [
                /** Eklenen bütçe sayısı. */
                'copied' => $count,
            ],
        ]);
    }

    public function show(int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (! $budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('view', $budget);

        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json(['data' => new BudgetResource($budget)]);
    }

    public function update(UpdateBudgetRequest $request, int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (! $budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('update', $budget);

        $this->budgetService->updateBudget($budget, $request->validatedWithMonth());
        $budget->load('category');
        $budget->status = $this->budgetService->statusFor($budget);

        return response()->json([
            'message' => __('Bütçe güncellendi.'),
            'data' => new BudgetResource($budget),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $budget = $this->budgetService->getBudget($id);
        if (! $budget) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('delete', $budget);

        $this->budgetService->deleteBudget($budget);

        return response()->json(['message' => __('Bütçe silindi.')]);
    }
}
