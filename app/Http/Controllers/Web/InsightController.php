<?php

namespace App\Http\Controllers\Web;

use App\Domain\Insight\InsightType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Insight\SnoozeInsightRequest;
use App\Models\FinancialInsight;
use App\Services\Insights\FinancialInsights;
use App\View\InsightText;
use App\View\Privacy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/** Finansal içgörüler (ADR 0062). Durum adreste (?durum=); geçersiz değer açık olanlara düşer. */
class InsightController extends Controller
{
    private const PER_PAGE = 20;

    private const TABS = ['acik' => 'open', 'ertelenen' => 'snoozed', 'gizlenen' => 'dismissed'];

    public function __construct(private FinancialInsights $insights) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $this->insights->ensureFresh($user);
        $asked = $request->query('durum');
        $tab = is_string($asked) && isset(self::TABS[$asked]) ? $asked : 'acik';
        $page = $this->insights->query($user, self::TABS[$tab])->paginate(self::PER_PAGE)->withQueryString();

        return view('insights.index', [
            'insights' => $page,
            'texts' => InsightText::for($page->items(), Privacy::enabled()),
            'tab' => $tab,
            'tabs' => array_keys(self::TABS),
            'groups' => InsightType::GROUPS,
            'muted' => $user->muted_insights ?? [],
        ]);
    }

    public function refresh(Request $request): RedirectResponse
    {
        $this->insights->refresh($request->user());

        return redirect()->route('insights.index')->with('status', __('insights.refreshed'));
    }

    public function read(int $insight): RedirectResponse
    {
        $this->insights->read($this->find($insight));

        return back();
    }

    public function dismiss(int $insight): RedirectResponse
    {
        $this->insights->dismiss($this->find($insight));

        return back()->with('status', __('insights.dismissed'));
    }

    public function snooze(SnoozeInsightRequest $request, int $insight): RedirectResponse
    {
        $this->insights->snooze($this->find($insight), (int) $request->validated('days'));

        return back()->with('status', __('insights.snoozed', ['days' => $request->validated('days')]));
    }

    public function restore(int $insight): RedirectResponse
    {
        $this->insights->restore($this->find($insight));

        return back()->with('status', __('insights.restored'));
    }

    /** Formda gösterilecek gruplar işaretlidir; işaretsizler kapatılır. */
    public function preferences(Request $request): RedirectResponse
    {
        $data = $request->validate(['shown' => ['nullable', 'array', 'max:'.count(InsightType::GROUPS)], 'shown.*' => ['string', 'in:'.implode(',', InsightType::GROUPS)]]);
        $this->insights->mute($request->user(), array_values(array_diff(InsightType::GROUPS, $data['shown'] ?? [])));

        return redirect()->route('insights.index')->with('status', __('insights.preferences.saved'));
    }

    private function find(int $id): FinancialInsight
    {
        $insight = $this->insights->find((int) auth()->id(), $id) ?? abort(404);
        Gate::authorize('update', $insight);

        return $insight;
    }
}
