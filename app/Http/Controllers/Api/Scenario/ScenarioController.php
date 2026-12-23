<?php

namespace App\Http\Controllers\Api\Scenario;

use App\Http\Controllers\Controller;
use App\Http\Requests\Scenario\RenameScenarioRequest;
use App\Http\Requests\Scenario\SaveScenarioChangeRequest;
use App\Http\Requests\Scenario\ScenarioRangeRequest;
use App\Http\Requests\Scenario\StoreScenarioRequest;
use App\Http\Resources\Scenario\ScenarioResource;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Services\Planning\Scenarios\ScenarioImpact;
use App\Services\Planning\Scenarios\Scenarios;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Senaryolar (ADR 0035): "ya olursa" denemeleri. Gerçek kayıtlara hiçbir işlem
 * yazılmaz. Yazan uçlar senaryoyu 12 aylık yeni sonucuyla döner.
 */
class ScenarioController extends Controller
{
    private const MONTHS = 12;

    public function __construct(private Scenarios $scenarios, private ScenarioImpact $impact) {}

    /** Senaryolar, en yenisi önce; her biri kendi birimindeki mevcut planla karşılaştırılır. */
    public function index(ScenarioRangeRequest $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $months = $request->integer('months', self::MONTHS);
        $scenarios = Scenario::with('adjustments')->where('user_id', $userId)->orderByDesc('id')->get();

        return response()->json([
            'data' => ScenarioResource::collection($this->scenarios->compare($userId, $scenarios, $months, BusinessDate::today())),
            'meta' => ['months' => $months],
        ]);
    }

    /** Şablondan senaryo açar. Aynı isteğin tekrarına karşı `Idempotency-Key` desteklenir. */
    public function store(StoreScenarioRequest $request): JsonResponse
    {
        $data = $request->validated();
        $template = (string) $data['template'];
        $scenario = $this->scenarios->create(
            (int) $request->user()->id,
            $data['name'] ?? __('scenarios.template.'.$template.'.name'),
            (string) $data['currency'],
            $template,
            $request->options(),
        );

        return response()->json([
            'message' => __('Senaryo eklendi.'),
            'data' => $this->resource($scenario),
        ], 201);
    }

    /** Senaryo, mevcut planla karşılaştırması ve gün gün bakiye çizgileri. */
    public function show(ScenarioRangeRequest $request, int $scenario): JsonResponse
    {
        $model = $this->find($scenario);
        if (! $model) {
            return $this->notFound('Senaryo bulunamadı.');
        }
        Gate::authorize('view', $model);
        $months = $request->integer('months', self::MONTHS);

        return response()->json([
            'data' => $this->resource($model, $months),
            'meta' => ['months' => $months],
        ]);
    }

    /** Yalnızca adını değiştirir. */
    public function update(RenameScenarioRequest $request, int $scenario): JsonResponse
    {
        $model = $this->find($scenario);
        if (! $model) {
            return $this->notFound('Senaryo bulunamadı.');
        }
        Gate::authorize('update', $model);

        $model->update($request->validated());

        return response()->json([
            'message' => __('Senaryonun adı değişti.'),
            'data' => $this->resource($model),
        ]);
    }

    /** Senaryoyu değişiklikleriyle kopyalar. `Idempotency-Key` desteklenir. */
    public function copy(int $scenario): JsonResponse
    {
        $model = $this->find($scenario);
        if (! $model) {
            return $this->notFound('Senaryo bulunamadı.');
        }
        Gate::authorize('view', $model);

        return response()->json([
            'message' => __('Senaryo kopyalandı.'),
            'data' => $this->resource($this->scenarios->copy($model)),
        ], 201);
    }

    public function destroy(int $scenario): JsonResponse
    {
        $model = $this->find($scenario);
        if (! $model) {
            return $this->notFound('Senaryo bulunamadı.');
        }
        Gate::authorize('delete', $model);

        $model->delete();

        return response()->json(['message' => __('Senaryo silindi.')]);
    }

    /**
     * Senaryoya değişiklik ekler. `kind` hangi alanların okunacağını belirler;
     * ötekiler yok sayılır. `Idempotency-Key` desteklenir.
     */
    public function storeChange(SaveScenarioChangeRequest $request, int $scenario): JsonResponse
    {
        $model = $this->find($scenario);
        if (! $model) {
            return $this->notFound('Senaryo bulunamadı.');
        }
        Gate::authorize('update', $model);

        $this->scenarios->addChange($model, $request->columns());

        return response()->json([
            'message' => __('Değişiklik eklendi.'),
            'data' => $this->resource($model),
        ], 201);
    }

    /** Değişikliğin bütün alanlarını yeniden yazar. */
    public function updateChange(SaveScenarioChangeRequest $request, int $scenario, int $change): JsonResponse
    {
        $model = $this->find($scenario);
        $row = $model ? $this->findChange($model, $change) : null;
        if (! $model || ! $row) {
            return $this->notFound('Değişiklik bulunamadı.');
        }
        Gate::authorize('update', $model);

        $row->update($request->columns());

        return response()->json([
            'message' => __('Değişiklik güncellendi.'),
            'data' => $this->resource($model),
        ]);
    }

    public function destroyChange(int $scenario, int $change): JsonResponse
    {
        $model = $this->find($scenario);
        $row = $model ? $this->findChange($model, $change) : null;
        if (! $model || ! $row) {
            return $this->notFound('Değişiklik bulunamadı.');
        }
        Gate::authorize('update', $model);

        $row->delete();

        return response()->json([
            'message' => __('Değişiklik silindi.'),
            'data' => $this->resource($model),
        ]);
    }

    private function resource(Scenario $scenario, int $months = self::MONTHS): ScenarioResource
    {
        $scenario->load('adjustments');
        $this->scenarios->compare((int) $scenario->user_id, $scenario->newCollection([$scenario]), $months, BusinessDate::today());
        $scenario->impact = $this->impact->for($scenario, $months, BusinessDate::today());

        return new ScenarioResource($scenario);
    }

    private function find(int $id): ?Scenario
    {
        return Scenario::whereKey($id)->where('user_id', auth()->id())->first();
    }

    private function findChange(Scenario $scenario, int $id): ?ScenarioChange
    {
        return $scenario->adjustments()->whereKey($id)->first();
    }
}
