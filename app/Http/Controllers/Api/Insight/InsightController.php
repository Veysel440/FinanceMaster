<?php

namespace App\Http\Controllers\Api\Insight;

use App\Http\Controllers\Controller;
use App\Http\Requests\Insight\SnoozeInsightRequest;
use App\Http\Requests\Insight\UpdateInsightPreferencesRequest;
use App\Http\Resources\Insight\InsightResource;
use App\Models\FinancialInsight;
use App\Services\Insights\FinancialInsights;
use App\View\InsightText;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Finansal içgörüler (ADR 0062). */
class InsightController extends Controller
{
    public function __construct(private FinancialInsights $insights) {}

    /**
     * Koşulu süren içgörüler, en önemlisi önce. Günün ilk isteğinde yeniden
     * hesaplanır. Metinler istek dilindedir; rakamlar kayıtlara dayanan tahminlerdir.
     */
    public function index(Request $request): JsonResponse
    {
        /** @var array{status?: string, per_page?: int} $input */
        $input = $request->validate([
            /** Varsayılan: open. */
            'status' => ['nullable', 'in:open,snoozed,dismissed'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);
        $user = $request->user();
        $this->insights->ensureFresh($user);
        $status = in_array($input['status'] ?? null, ['snoozed', 'dismissed'], true) ? $input['status'] : 'open';
        $page = $this->insights->query($user, $status)->paginate((int) ($input['per_page'] ?? 20));
        $texts = InsightText::for($page->items());

        return response()->json([
            'data' => InsightResource::collection(array_map(fn (FinancialInsight $i) => ['insight' => $i, 'text' => $texts[$i->id]], $page->items())),
            'meta' => [
                'current_page' => $page->currentPage(),
                'last_page' => $page->lastPage(),
                'per_page' => $page->perPage(),
                'total' => $page->total(),
                /** @var list<string> Kapatılan gruplar. */
                'muted' => $user->muted_insights ?? [],
            ],
        ]);
    }

    /** İçgörüleri beklemeden yeniden hesaplar. Gizleme, erteleme ve okundu seçimleri korunur. */
    public function refresh(Request $request): Response
    {
        $this->insights->refresh($request->user());

        return response()->noContent();
    }

    public function show(Request $request, int $insight): JsonResponse
    {
        return $this->act($request, $insight, 'view', fn () => null);
    }

    public function read(Request $request, int $insight): JsonResponse
    {
        return $this->act($request, $insight, 'update', $this->insights->read(...));
    }

    /** Gizlenen içgörü aynı dönemde yeniden çıkmaz. */
    public function dismiss(Request $request, int $insight): JsonResponse
    {
        return $this->act($request, $insight, 'update', $this->insights->dismiss(...));
    }

    public function snooze(SnoozeInsightRequest $request, int $insight): JsonResponse
    {
        return $this->act($request, $insight, 'update', fn (FinancialInsight $i) => $this->insights->snooze($i, (int) $request->validated('days')));
    }

    /** Gizlemeyi ya da ertelemeyi geri alır. */
    public function restore(Request $request, int $insight): JsonResponse
    {
        return $this->act($request, $insight, 'update', $this->insights->restore(...));
    }

    public function preferences(UpdateInsightPreferencesRequest $request): JsonResponse
    {
        $this->insights->mute($request->user(), array_values($request->validated('muted')));

        return response()->json(['data' => [
            /** @var list<string> */
            'muted' => $request->user()->muted_insights ?? [],
        ]]);
    }

    /** @param  callable(FinancialInsight): void  $change */
    private function act(Request $request, int $id, string $ability, callable $change): JsonResponse
    {
        $insight = $this->insights->find((int) $request->user()->id, $id);
        if ($insight === null) {
            return $this->notFound('İçgörü bulunamadı.');
        }
        Gate::authorize($ability, $insight);
        $change($insight);

        return response()->json(['data' => new InsightResource(['insight' => $insight, 'text' => InsightText::for([$insight])[$insight->id]])]);
    }
}
