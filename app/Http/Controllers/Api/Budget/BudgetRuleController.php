<?php

namespace App\Http\Controllers\Api\Budget;

use App\Actions\Budget\ChangeBudgetPeriod;
use App\Actions\Budget\ChangeBudgetRollover;
use App\Http\Controllers\Controller;
use App\Http\Requests\Budget\MoveBudgetPeriodRequest;
use App\Http\Requests\Budget\SaveBudgetRolloverRequest;
use App\Http\Resources\Budget\BudgetPeriodResource;
use App\Http\Resources\Budget\BudgetResource;
use App\Http\Resources\Budget\BudgetRolloverResource;
use App\Models\Budget;
use App\Models\BudgetRollover;
use App\Models\User;
use App\Services\Budget\BudgetCalendar;
use App\Services\Budget\PaydayDetector;
use App\Services\Budget\PeriodTotals;
use App\Services\Budget\Rollovers;
use App\Services\BudgetService;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Bütçe kuralları: dönem sınırları (ADR 0039) ve kategorinin devri (ADR 0041).
 * Dönemin günü ve tatil kayması `PUT /settings` ile değişir.
 */
class BudgetRuleController extends Controller
{
    public function __construct(
        private BudgetService $budgets,
        private BudgetCalendar $calendar,
        private PeriodTotals $totals,
    ) {}

    /** Bir dönemin ilk ve son günü. `month` dönemin adıdır ("2026-12"); `current` bugünün dönemidir. */
    public function period(Request $request, string $month): JsonResponse
    {
        return response()->json(['data' => $this->periodResource($request->user(), $month)]);
    }

    /**
     * Gelir kayıtlarından bulunan maaş günü. Yalnızca öneridir; ayar `PUT /settings` ile
     * değişir. Dönem zaten ayarlandıysa ya da düzenli bir gün bulunamazsa null.
     */
    public function suggestPeriod(Request $request, PaydayDetector $detector): JsonResponse
    {
        $user = $request->user();
        $suggested = $this->calendar->for((int) $user->id)->isCalendar() ? $detector->suggest((int) $user->id, (string) $user->currency, BusinessDate::today()) : null;

        return response()->json([
            /** @var array{day: int, shift: 'none'|'before'|'after', payments: int}|null `payments`: kurala uyan gelir kaydı sayısı. */
            'data' => $suggested,
        ]);
    }

    /**
     * Tek bir dönemin başlangıcını seçer: maaş o ay erken ya da geç yattı.
     * Önceki dönemin sonu da kayar. Dönem takvim ayıysa ya da gün aralığın
     * (`move_range`) dışındaysa 422.
     */
    public function movePeriod(MoveBudgetPeriodRequest $request, string $month, ChangeBudgetPeriod $change): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $change->move($userId, $month, $request->validated('starts_on'));

        return response()->json([
            'message' => __('Dönem başlangıcı kaydedildi.'),
            'data' => $this->periodResource($request->user(), $month),
        ]);
    }

    /** Devreden kategoriler ve kuralları. */
    public function rollovers(Request $request): JsonResponse
    {
        $rules = BudgetRollover::with('category')->where('user_id', $request->user()->id)->orderBy('category_id')->get();

        return response()->json(['data' => BudgetRolloverResource::collection($rules)]);
    }

    /**
     * Bütçenin kategorisine devir kuralı koyar ya da kuralı değiştirir. Kural
     * kategorinin aynı para birimindeki bütün aylarına uygulanır.
     */
    public function saveRollover(SaveBudgetRolloverRequest $request, int $budget, ChangeBudgetRollover $change, Rollovers $rollovers): JsonResponse
    {
        $model = $this->budgets->getBudget($budget);
        if (! $model) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('update', $model);

        $change->set($model, $request->rollover());

        return response()->json([
            'message' => __('Devir kuralı kaydedildi.'),
            'data' => new BudgetRolloverResource($rollovers->rules((int) $model->user_id, [(int) $model->category_id])->firstOrFail()),
            'budget' => $this->budgetResource($model),
        ]);
    }

    /** Kategorinin devir kuralını kaldırır; bütün aylarda devir sıfırlanır. */
    public function removeRollover(int $budget, ChangeBudgetRollover $change): JsonResponse
    {
        $model = $this->budgets->getBudget($budget);
        if (! $model) {
            return $this->notFound('Bütçe bulunamadı.');
        }
        Gate::authorize('update', $model);

        if (! $change->set($model, null)) {
            return $this->notFound('Devir kuralı bulunamadı.');
        }

        return response()->json([
            'message' => __('Devir kuralı kaldırıldı.'),
            'budget' => $this->budgetResource($model),
        ]);
    }

    /** Kategorinin devir kuralını, bütçesi silinmiş olsa da kaldırır. */
    public function destroyRollover(Request $request, int $category, ChangeBudgetRollover $change): JsonResponse
    {
        if (! $change->remove((int) $request->user()->id, $category)) {
            return $this->notFound('Devir kuralı bulunamadı.');
        }

        return response()->json(['message' => __('Devir kuralı kaldırıldı.')]);
    }

    private function budgetResource(Budget $budget): BudgetResource
    {
        $budget->status = $this->budgets->statusFor($budget);

        return new BudgetResource($budget);
    }

    private function periodResource(User $user, string $month): BudgetPeriodResource
    {
        $periods = $this->calendar->for((int) $user->id);
        $current = $periods->containing(BusinessDate::today())->month;
        $month = $month === 'current' ? $current : $month;
        $currency = (string) ($user->currency ?: 'TRY');

        return new BudgetPeriodResource([
            'periods' => $periods, 'month' => $month, 'current' => $current,
            'currency' => $currency, 'totals' => $this->totals->for((int) $user->id, $currency, $periods->of($month)),
        ]);
    }
}
