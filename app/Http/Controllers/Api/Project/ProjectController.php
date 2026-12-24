<?php

namespace App\Http\Controllers\Api\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\LinkTransactionsRequest;
use App\Http\Requests\Project\SaveProjectRequest;
use App\Http\Resources\Project\ProjectReportResource;
use App\Http\Resources\Project\ProjectResource;
use App\Models\Project;
use App\Services\Projects\ProjectBudgets;
use App\Services\Projects\ProjectReport;
use App\Services\Projects\Projects;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Projeler (ADR 0066). İşlem projeye `project_id` ile bağlanır; kategori, bütçe ve raporlar değişmez. */
class ProjectController extends Controller
{
    public function __construct(private Projects $projects, private ProjectBudgets $budgets) {}

    /** Sürenler önce, ada göre. */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $totals = Projects::totals($userId);

        $projects = Project::listOf($userId);
        $budgets = $this->budgets->of($userId, $projects, BusinessDate::today());

        return response()->json(['data' => ProjectResource::collection(
            $projects->map(fn (Project $p) => ['project' => $p, 'totals' => $totals[$p->id] ?? [], 'budget' => $budgets[$p->id] ?? null]),
        )]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveProjectRequest $request): JsonResponse
    {
        $project = $this->projects->create((int) $request->user()->id, $request->project());

        return response()->json([
            'message' => __('Proje eklendi.'),
            'data' => new ProjectResource(['project' => $project, 'totals' => [], 'budget' => $this->budget($project)]),
        ], 201);
    }

    /** Proje ve maliyeti: para birimi başına kategori dağılımı, günlük ya da aylık ortalama. */
    public function show(int $id): JsonResponse
    {
        $project = $this->find($id);
        if (! $project) {
            return $this->notFound('Proje bulunamadı.');
        }
        Gate::authorize('view', $project);
        $report = ProjectReport::of($project);

        return response()->json([
            'data' => new ProjectResource(['project' => $project, 'totals' => $report, 'budget' => $this->budget($project)]),
            'meta' => ['report' => ProjectReportResource::collection(
                array_map(fn (string $currency, array $r) => ['currency' => $currency, ...$r], array_keys($report), $report),
            )],
        ]);
    }

    /** Gönderilmeyen alan değişmez. */
    public function update(SaveProjectRequest $request, int $id): JsonResponse
    {
        $project = $this->find($id);
        if (! $project) {
            return $this->notFound('Proje bulunamadı.');
        }
        Gate::authorize('update', $project);
        $this->projects->update($project, $request->project());

        return response()->json([
            'message' => __('Proje güncellendi.'),
            'data' => new ProjectResource(['project' => $project->refresh(), 'totals' => ProjectReport::of($project), 'budget' => $this->budget($project)]),
        ]);
    }

    /**
     * Var olan işlemleri projeye bağlar. Yalnızca projesi olmayanlar bağlanır; `linked` bağlanan
     * sayıdır, gönderilenden az olabilir. Tek işlemi başka projeye taşımak için işlem güncellenir.
     */
    public function link(LinkTransactionsRequest $request, int $id): JsonResponse
    {
        $project = $this->find($id);
        if (! $project) {
            return $this->notFound('Proje bulunamadı.');
        }
        Gate::authorize('update', $project);

        return response()->json(['data' => ['linked' => $this->projects->link($project, $request->ids())]]);
    }

    /** İşlemler silinmez; yalnızca projeyle bağları kalkar. */
    public function destroy(int $id): JsonResponse
    {
        $project = $this->find($id);
        if (! $project) {
            return $this->notFound('Proje bulunamadı.');
        }
        Gate::authorize('delete', $project);
        $this->projects->delete($project);

        return response()->json(['message' => __('Proje silindi.')]);
    }

    /** @return array{currency: string, monthly: bool, budget: int, spent: int, remaining: int, percent: int, upcoming: int, days: int|null, daily: int|null}|null */
    private function budget(Project $project): ?array
    {
        return $this->budgets->of((int) $project->user_id, collect([$project]), BusinessDate::today())[$project->id] ?? null;
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Project
    {
        return Project::where('user_id', auth()->id())->find($id);
    }
}
