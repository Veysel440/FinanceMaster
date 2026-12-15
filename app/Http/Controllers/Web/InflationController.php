<?php

namespace App\Http\Controllers\Web;

use App\Domain\Inflation\CpiGroup;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inflation\UpdateCategoryGroupRequest;
use App\Models\Category;
use App\Services\BudgetService;
use App\Services\Inflation\InflationCalculator;
use App\Services\Insights\IncomeThreshold;
use App\Support\BusinessDate;
use App\View\MoneyFormatter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Kişisel enflasyon (API ile aynı hesap, ADR 0028): resmî TÜFE ile kıyas,
 * aylık seyir, sepet (kategori → TÜFE grubu seçimi), alım gücü ve gelir
 * eşiği, hedeflerin enflasyonlu karşılığı ve gelecek ayın bütçe önerileri.
 *
 * Bütçe önerisini uygularken tutar istemciden alınmaz: öneri sunucuda
 * yeniden hesaplanır; yalnızca o an önerilen kategori ve tutar kurulur.
 */
class InflationController extends Controller
{
    public function show(Request $request, InflationCalculator $calculator): View
    {
        $user = $request->user();
        $currency = (string) ($user->currency ?: 'TRY');
        $profile = $calculator->profile((int) $user->id, $currency, BusinessDate::today());

        $threshold = null;
        if (($profile['status'] ?? null) === 'ok' && isset($profile['purchasing']['months'])) {
            $threshold = IncomeThreshold::compute($profile['purchasing']['months'], (float) $profile['personal']['change']);
        }

        return view('inflation.index', [
            'p' => $profile,
            'currency' => $currency,
            'threshold' => $threshold,
            'groups' => CpiGroup::values(),
        ]);
    }

    /** Kategorinin TÜFE grubunu seçer; boş seçim kaydı siler (addan tahmine döner). */
    public function updateCategory(UpdateCategoryGroupRequest $request, int $category): RedirectResponse
    {
        $user = $request->user();
        $model = Category::query()
            ->whereKey($category)
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhere('is_default', true))
            ->first() ?? abort(404);

        $group = $request->validated('cpi_group');
        if ($group === null) {
            DB::table('category_cpi_groups')->where('user_id', $user->id)->where('category_id', $model->id)->delete();
        } else {
            DB::table('category_cpi_groups')->upsert(
                [['user_id' => $user->id, 'category_id' => $model->id, 'cpi_group' => CpiGroup::from((string) $group)->value, 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'category_id'],
                ['cpi_group', 'updated_at'],
            );
        }

        $label = $group === null ? __('inflation.basket.guessed') : __('inflation.groups.'.$group);

        return redirect()->to(route('inflation.index').'#sepet')
            ->with('status', __('inflation.basket.saved', ['category' => $model->name, 'group' => $label]));
    }

    /** Gelecek ayın bütçesini, sunucuda yeniden hesaplanan öneriyle kurar. */
    public function applyBudget(Request $request, int $category, InflationCalculator $calculator, BudgetService $budgets): RedirectResponse
    {
        $user = $request->user();
        $currency = (string) ($user->currency ?: 'TRY');
        $profile = $calculator->profile((int) $user->id, $currency, BusinessDate::today());

        $suggestion = null;
        foreach ($profile['plans']['budgets'] ?? [] as $s) {
            if ($s['category_id'] === $category) {
                $suggestion = $s;
            }
        }
        $back = redirect()->to(route('inflation.index').'#butce');
        if ($suggestion === null) {
            return $back->withErrors(['budget' => __('inflation.budgets.applyFailed')]);
        }

        try {
            $budgets->createBudget([
                'category_id' => $suggestion['category_id'],
                'amount' => Money::ofMinor($suggestion['suggested_minor'], Currency::from($currency))->toDecimal(),
                'month' => $suggestion['month'].'-01',
            ]);
        } catch (UniqueConstraintViolationException) {
            // Aynı ayın bütçesi başka sekmeden az önce kuruldu.
            return $back->withErrors(['budget' => __('inflation.budgets.applyFailed')]);
        }

        return $back->with('status', __('inflation.budgets.applied', [
            'category' => $suggestion['category'],
            'month' => CarbonImmutable::createFromFormat('!Y-m', $suggestion['month'])?->locale(app()->getLocale())->translatedFormat('F Y'),
            'amount' => MoneyFormatter::format($suggestion['suggested_minor'], $currency, app()->getLocale(), false),
        ]));
    }
}
