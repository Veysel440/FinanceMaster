<?php

namespace App\Http\Controllers\Api\Project;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\LinkTransactionsRequest;
use App\Http\Requests\Project\SaveProjectRequest;
use App\Http\Resources\Project\ProjectReportResource;
use App\Http\Resources\Project\ProjectResource;
use App\Models\Project;
use App\Services\Projects\ProjectReport;
use App\Services\Projects\Projects;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Projeler (ADR 0066). İşlem projeye `project_id` ile bağlanır; kategori, bütçe ve raporlar değişmez. */
class ProjectController extends Controller
{
    public function __construct(private Projects $projects) {}

    /** Sürenler önce, ada göre. */
    public function index(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $totals = Projects::totals($userId);

        return response()->json(['data' => ProjectResource::collection(
            Project::listOf($userId)->map(fn (Project $p) => ['project' => $p, 'totals' => $totals[$p->id] ?? []]),
        )]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveProjectRequest $request): JsonResponse
    {
        $project = $this->projects->create((int) $request->user()->id, $request->project());

        return response()->json([
            'message' => __('Proje eklendi.'),
            'data' => new ProjectResource(['project' => $project, 'totals' => []]),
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
            'data' => new ProjectResource(['project' => $project, 'totals' => $report]),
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
            'data' => new ProjectResource(['project' => $project->refresh(), 'totals' => ProjectReport::of($project)]),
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

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Project
    {
        return Project::where('user_id', auth()->id())->find($id);
    }
}
