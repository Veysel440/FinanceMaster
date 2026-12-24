<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\SaveProjectRequest;
use App\Models\Project;
use App\Models\Transaction;
use App\Services\Projects\ProjectReport;
use App\Services\Projects\Projects;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Projelerim (ADR 0066): bir amacın kategorilere dağılan maliyeti. */
class ProjectController extends Controller
{
    /** Proje sayfasındaki son işlem sayısı; tamamı işlem defterinde süzülür. */
    private const RECENT = 10;

    public function __construct(private Projects $projects) {}

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $projects = Project::listOf($userId);

        return view('projects.index', [
            'projects' => $projects,
            'totals' => Projects::totals($userId),
            'editing' => $request->filled('duzenle') ? $projects->firstWhere('id', $request->integer('duzenle')) : null,
        ]);
    }

    public function store(SaveProjectRequest $request): RedirectResponse
    {
        $project = $this->projects->create((int) $request->user()->id, $request->project());

        return redirect()->route('projects.show', $project->id)->with('status', __('projects.toast.created'));
    }

    public function show(int $project): View
    {
        $model = $this->find($project);
        Gate::authorize('view', $model);

        return view('projects.show', [
            'project' => $model,
            'report' => ProjectReport::of($model),
            'recent' => Transaction::with('category')->where('user_id', $model->user_id)->where('project_id', $model->id)
                ->latest('date')->latest('id')->limit(self::RECENT)->get(),
        ]);
    }

    public function update(SaveProjectRequest $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $this->projects->update($model, $request->project());

        return redirect()->route('projects.show', $model->id)->with('status', __('projects.toast.updated'));
    }

    public function destroy(int $project): RedirectResponse
    {
        $model = $this->find($project);
        Gate::authorize('delete', $model);
        $this->projects->delete($model);

        return redirect()->route('projects.index')->with('status', __('projects.toast.deleted'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): Project
    {
        return Project::where('user_id', auth()->id())->find($id) ?? abort(404);
    }
}
