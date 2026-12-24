<?php

namespace App\Http\Controllers\Web;

use App\Actions\Rules\SaveTransactionRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreRuleForm;
use App\Http\Requests\Web\UpdateRuleForm;
use App\Models\Account;
use App\Models\Category;
use App\Models\Project;
use App\Models\TransactionRule;
use App\Services\Categorization\CategorySuggester;
use App\Services\CategoryService;
use App\Services\Rules\RuleSet;
use App\Services\Rules\RuleShadows;
use Collator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * Kategori kuralları: denenme sırasıyla liste, gölgede kalan kural uyarısı,
 * "kuralı dene" kutusu (?dene=) ve yanda ekleme/düzeltme formu. Var olan
 * kayıtlara uygulama iki adımdır: önizleme sayfası kaç kaydın değişeceğini
 * gösterir, onay kuralın o anki sürümüyle gönderilir; arada kural değiştiyse
 * uygulanmaz.
 */
class RuleController extends Controller
{
    public function __construct(
        private SaveTransactionRule $save,
        private CategoryService $categories,
    ) {}

    public function index(Request $request, CategorySuggester $suggester): View
    {
        $userId = (int) $request->user()->id;
        $rules = TransactionRule::with('account:id,name', 'category:id,name', 'project')
            ->where('user_id', $userId)
            ->orderBy('priority')->orderBy('id')
            ->get();
        $categories = $this->sortedCategories();

        // Kuralı dene: kayıt fişindeki öneriyle aynı yol (önce kurallar, sonra geçmiş).
        $probe = null;
        $text = $request->query('dene');
        if (is_string($text) && trim($text) !== '' && mb_strlen($text) <= 200) {
            $rule = (new RuleSet($rules->where('is_active', true)->values()->all()))->match($text);
            $history = $rule === null ? $suggester->history($userId)->match($text) : null;
            $probe = [
                'text' => $text,
                'rule' => $rule,
                'category' => $history !== null ? $categories->firstWhere('id', $history['category_id'])?->name : null,
            ];
        }

        return view('rules.index', [
            'rules' => $rules,
            'shadows' => RuleShadows::find($rules),
            'probe' => $probe,
            'editing' => $request->filled('duzenle') ? $rules->firstWhere('id', $request->integer('duzenle')) : null,
            'accounts' => Account::where('user_id', $userId)->active()->orderBy('id')->get(['id', 'name', 'currency']),
            'categories' => $categories,
            'projects' => Project::listOf($userId),
            'currency' => (string) $request->user()->currency,
        ]);
    }

    public function store(StoreRuleForm $request): RedirectResponse
    {
        $this->save->create((int) $request->user()->id, $request->validated());

        return redirect()->route('rules.index')->with('status', __('rules.toast.created'));
    }

    public function update(UpdateRuleForm $request, int $rule): RedirectResponse
    {
        $this->save->update($this->find($rule), $request->validated());

        return redirect()->route('rules.index')->with('status', __('rules.toast.updated'));
    }

    public function toggle(Request $request, int $rule): RedirectResponse
    {
        $model = $this->find($rule);
        $active = filter_var($request->validate(['is_active' => ['required', 'boolean']])['is_active'], FILTER_VALIDATE_BOOLEAN);
        $this->save->update($model, ['is_active' => $active]);

        return back()->with('status', __('rules.toast.updated'));
    }

    public function destroy(int $rule): RedirectResponse
    {
        $this->save->delete($this->find($rule));

        return redirect()->route('rules.index')->with('status', __('rules.toast.deleted'));
    }

    /** Önizleme: hiçbir şey yazmaz. */
    public function preview(int $rule): View
    {
        $model = $this->find($rule)->load('category:id,name', 'project');

        return view('rules.apply', [
            'rule' => $model,
            'result' => $this->save->apply($model, dryRun: true),
            'version' => self::version($model),
        ]);
    }

    public function apply(Request $request, int $rule): RedirectResponse
    {
        $model = $this->find($rule);
        $version = $request->validate(['surum' => ['required', 'string', 'size:32']])['surum'];
        if (! hash_equals(self::version($model), $version)) {
            return redirect()->route('rules.preview', $model->id)->withErrors(['form' => __('web.rules.changed')]);
        }

        $result = $this->save->apply($model, dryRun: false);
        $message = $result['truncated']
            ? __('rules.apply.partial', ['count' => $result['applied']])
            : trans_choice('rules.apply.done', $result['applied'], ['count' => $result['applied']]);

        return redirect()->route('rules.index')->with('status', $message);
    }

    /**
     * Kuralın eşleşmeyi ve sonucu belirleyen alanlarının özeti. Önizleme ile
     * onay arasında kural düzenlenirse özet değişir ve onay geçersiz olur.
     */
    private static function version(TransactionRule $rule): string
    {
        return hash('xxh128', json_encode([
            $rule->match_type, $rule->pattern, $rule->type, $rule->account_id, $rule->amount_min_minor,
            $rule->amount_max_minor, $rule->currency, $rule->category_id, $rule->rename_to, $rule->project_id,
            $rule->project?->starts_on?->toDateString(), $rule->project?->ends_on?->toDateString(),
        ], JSON_THROW_ON_ERROR));
    }

    /** Başkasının kuralı da "yok" görünür. */
    private function find(int $id): TransactionRule
    {
        return TransactionRule::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }

    /** @return Collection<int, Category> */
    private function sortedCategories()
    {
        $collator = new Collator(app()->getLocale());

        return $this->categories->getUserCategories()
            ->sort(fn ($a, $b) => ((bool) $a->is_default <=> (bool) $b->is_default) ?: $collator->compare($a->name, $b->name))
            ->values();
    }
}
