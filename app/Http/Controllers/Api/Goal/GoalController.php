<?php

namespace App\Http\Controllers\Api\Goal;

use App\Actions\Goals\RecordGoalContribution;
use App\Actions\Goals\ReverseGoalAutosave;
use App\Http\Controllers\Controller;
use App\Http\Requests\Goal\SaveGoalAutosaveRequest;
use App\Http\Requests\Goal\StoreGoalContributionRequest;
use App\Http\Requests\Goal\StoreGoalRequest;
use App\Http\Requests\Goal\UpdateGoalRequest;
use App\Http\Resources\Goal\GoalAutosaveRunResource;
use App\Http\Resources\Goal\GoalContributionResource;
use App\Http\Resources\Goal\GoalResource;
use App\Models\GoalContribution;
use App\Services\Goals\GoalAutosavePlans;
use App\Services\GoalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class GoalController extends Controller
{
    public function __construct(
        protected GoalService $goalService
    ) {}

    /** Açık hedefler. Arşivdekiler de (sonda) için `?archived=1`. */
    public function index(Request $request): JsonResponse
    {
        return response()->json([
            'data' => GoalResource::collection($this->goalService->getUserGoals($request->boolean('archived'))),
        ]);
    }

    /** Hedef açar; `current_amount` başlangıç birikimi olarak yazılır. `Idempotency-Key` desteklenir. */
    public function store(StoreGoalRequest $request): JsonResponse
    {
        $goal = $this->goalService->createGoal($request->validated());

        return response()->json([
            'message' => __('Hedef başarıyla eklendi.'),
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
            'message' => __('Hedef başarıyla güncellendi.'),
            'data' => new GoalResource($goal),
        ]);
    }

    /**
     * Katkı ya da otomatik birikim geçmişi olan hedef silinmez, arşivlenir ve
     * otomatik birikimi durur; geçmişi olmayan hedef silinir. Yanıttaki
     * `result` hangisinin olduğunu söyler (ADR 0032).
     */
    public function destroy(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('delete', $goal);

        $result = $this->goalService->removeGoal($goal);

        return response()->json([
            'message' => $result === 'archived'
                ? __('Hedefin birikim geçmişi olduğu için silinmedi, arşivlendi.')
                : __('Hedef başarıyla silindi.'),
            /** @var 'archived'|'deleted' */
            'result' => $result,
        ]);
    }

    /**
     * Arşivlenen hedefi geri açar; açık hedefte değişiklik yapmaz. Otomatik
     * birikim duraklatılmış kalır, sürdürmek ayrı bir istektir.
     */
    public function restore(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $this->goalService->restoreGoal($goal);

        return response()->json([
            'message' => __('Hedef arşivden çıkarıldı.'),
            'data' => new GoalResource($goal->refresh()->load('autosave')),
        ]);
    }

    /** Otomatik birikimin aylık çalışmaları, en yeniden eskiye. */
    public function autosaveRuns(int $id): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('view', $goal);

        $runs = $goal->autosaveRuns()->orderByDesc('period')->orderByDesc('id')->get();

        return response()->json(['data' => GoalAutosaveRunResource::collection($runs)]);
    }

    /**
     * Otomatik birikimin bir ayını geri alır: katkı ve varsa transfer tek
     * işlemde silinir, kayıt "geri alındı" olarak kalır ve o ay yeniden
     * işlenmez. Hedef ya da hesap arşivdeyse, ay zaten geri alındıysa ya da
     * o ay para ayrılmadıysa 409. `Idempotency-Key` desteklenir (ADR 0032).
     */
    public function reverseAutosaveRun(int $id, int $runId, ReverseGoalAutosave $reverse): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);
        if (! $goal->autosaveRuns()->whereKey($runId)->exists()) {
            return $this->notFound('Otomatik birikim kaydı bulunamadı.');
        }

        $run = $reverse->handle($goal, $runId);

        return response()->json([
            'message' => __('Otomatik birikim geri alındı.'),
            'data' => new GoalAutosaveRunResource($run),
            'goal' => new GoalResource($goal->refresh()->load('autosave')),
        ]);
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
        // Otomatik birikimden gelen katkılar: silinmez, çalışmasıyla geri alınır.
        $runs = $goal->autosaveRuns()->whereNotNull('goal_contribution_id')->pluck('id', 'goal_contribution_id');
        $items->each(fn (GoalContribution $c) => $c->setAttribute('autosave_run_id', $runs[$c->id] ?? null));

        return response()->json(['data' => GoalContributionResource::collection($items)]);
    }

    /**
     * Hedefe katkı ekler (artı tutar) ya da hedeften geri alır (eksi tutar).
     * Hesap bakiyesini değiştirmez. Biriken tutar eksiye düşecekse 422;
     * arşivlenmiş hedefte 409 `goal_archived`.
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
            'message' => __('Katkı eklendi.'),
            'data' => new GoalContributionResource($contribution),
            'goal' => new GoalResource($goal->refresh()),
        ], 201);
    }

    /**
     * Otomatik birikim planını kurar ya da değiştirir (ADR 0025). Her ay `day`
     * gününde sabit tutar ya da önceki ayın gelirinin yüzdesi hedefe ayrılır;
     * iki hesap verilirse aynı tutar kaynaktan birikim hesabına transfer edilir.
     * Tutar hedefte kalanı aşmaz; bir ay iki kez ayrılmaz.
     */
    public function saveAutosave(SaveGoalAutosaveRequest $request, int $id, GoalAutosavePlans $plans): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        $plans->save($goal, $request->validated());

        return response()->json([
            'message' => __('Otomatik birikim kaydedildi.'),
            'data' => new GoalResource($goal->refresh()->load('autosave')),
        ]);
    }

    /** Otomatik birikim planını kaldırır; geçmiş katkılar ve transferler kalır. */
    public function removeAutosave(int $id, GoalAutosavePlans $plans): JsonResponse
    {
        $goal = $this->goalService->getGoal($id);
        if (! $goal) {
            return $this->notFound('Hedef bulunamadı.');
        }
        Gate::authorize('update', $goal);

        if (! $plans->remove($goal)) {
            return $this->notFound('Otomatik birikim bulunamadı.');
        }

        return response()->json([
            'message' => __('Otomatik birikim kaldırıldı.'),
            'data' => new GoalResource($goal->refresh()->load('autosave')),
        ]);
    }

    /**
     * Katkıyı siler; biriken tutar eksiye düşecekse 422. Otomatik birikimden
     * gelen katkı silinmez (409 `autosave_linked`); çalışması geri alınır.
     * Arşivlenmiş hedefte 409 `goal_archived`.
     */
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
            'message' => __('Katkı silindi.'),
            'goal' => new GoalResource($goal->refresh()),
        ]);
    }
}
