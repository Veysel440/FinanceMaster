<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Project\LinkTransactionsRequest;
use App\Http\Requests\Transaction\IndexTransactionRequest;
use App\Http\Requests\Web\SaveProjectForm;
use App\Models\Project;
use App\Models\Transaction;
use App\Queries\TransactionFilters;
use App\Services\Projects\ProjectBudgets;
use App\Services\Projects\ProjectReport;
use App\Services\Projects\Projects;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Projelerim (ADR 0066): bir amacın kategorilere dağılan maliyeti. */
class ProjectController extends Controller
{
    /** Proje sayfasındaki son işlem sayısı; tamamı işlem defterinde süzülür. */
    private const RECENT = 10;

    public function __construct(private Projects $projects, private ProjectBudgets $budgets) {}

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $projects = Project::listOf($userId);

        return view('projects.index', [
            'projects' => $projects,
            'totals' => Projects::totals($userId),
            'budgets' => $this->budgets->of($userId, $projects, BusinessDate::today()),
            'editing' => $request->filled('duzenle') ? $projects->firstWhere('id', $request->integer('duzenle')) : null,
        ]);
    }

    public function store(SaveProjectForm $request): RedirectResponse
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
            'budget' => $this->budgets->of((int) $model->user_id, collect([$model]), BusinessDate::today())[$model->id] ?? null,
            'recent' => Transaction::with('category')->where('user_id', $model->user_id)->where('project_id', $model->id)
                ->latest('date')->latest('id')->limit(self::RECENT)->get(),
        ]);
    }

    public function update(SaveProjectForm $request, int $project): RedirectResponse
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

    /** Projesi olmayan işlemler, defterin süzgeçleriyle. İlk açılışta tarihler projenin günleridir. */
    public function candidates(Request $request, int $project): View
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $filters = IndexTransactionRequest::fromAddress($request);
        unset($filters['project_id']);
        if (! $request->has('from') && ! $request->has('to')) {
            $filters += array_filter(['from' => $model->starts_on?->toDateString(), 'to' => $model->ends_on?->toDateString()]);
        }
        $found = TransactionFilters::apply(Transaction::with('category', 'account')->where('transactions.user_id', $model->user_id)->whereNull('transactions.project_id')
            ->where('transactions.amount_minor', '>', 0), $model->user_id, $filters) // Ters kayıt tek başına bağlanmaz; asıl işlemi izler.
            ->latest('date')->latest('id')->limit(Projects::LINK_LIMIT + 1)->get();

        return view('projects.link', [
            'project' => $model,
            'filters' => $filters,
            'more' => $found->count() > Projects::LINK_LIMIT,
            'items' => $found->take(Projects::LINK_LIMIT),
        ]);
    }

    public function link(LinkTransactionsRequest $request, int $project): RedirectResponse
    {
        $model = $this->find($project);
        Gate::authorize('update', $model);
        $count = $this->projects->link($model, $request->ids());

        return redirect()->route('projects.show', $model->id)->with('status', trans_choice('projects.link.done', $count, ['count' => $count]));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): Project
    {
        return Project::where('user_id', auth()->id())->find($id) ?? abort(404);
    }
}
