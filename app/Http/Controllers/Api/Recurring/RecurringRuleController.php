<?php

namespace App\Http\Controllers\Api\Recurring;

use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recurring\PayOccurrenceRequest;
use App\Http\Requests\Recurring\StoreRecurringRuleRequest;
use App\Http\Requests\Recurring\UpdateRecurringRuleRequest;
use App\Http\Resources\Recurring\RecurringOutlookResource;
use App\Http\Resources\Recurring\RecurringPendingResource;
use App\Http\Resources\Recurring\RecurringRuleResource;
use App\Http\Resources\Recurring\RecurringSuggestionResource;
use App\Http\Resources\Transaction\TransactionResource;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Services\Insights\RecurringOutlook;
use App\Services\Planning\RecurringSuggestions;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Tekrarlayan gelir/gider kuralları. Tekrarlar her gün zamanlayıcıyla
 * (`finance:generate-recurring`) işlem olarak yazılır.
 */
class RecurringRuleController extends Controller
{
    /**
     * Kullanıcının tüm kuralları: çalışanlar önce, sıradaki tarihe göre. `meta.outlook`: para birimi
     * başına bu ay kalan, gelecek ay yazılacak ve ortalama aylık tutar; duran ve biten kurallar sayılmaz.
     */
    public function index(Request $request): JsonResponse
    {
        $rules = RecurringRule::with('account', 'category')
            ->where('user_id', $request->user()->id)
            ->orderByRaw('paused_at IS NOT NULL')
            ->orderByRaw('next_run_on IS NULL')
            ->orderBy('next_run_on')
            ->get();

        $outlook = RecurringOutlook::of($rules, BusinessDate::today());

        return response()->json([
            'data' => RecurringRuleResource::collection($rules),
            'meta' => ['outlook' => RecurringOutlookResource::collection(
                array_map(fn (string $currency, array $o) => ['currency' => $currency, ...$o], array_keys($outlook), $outlook),
            )],
        ]);
    }

    /**
     * Elle girilmiş kayıtlarda bulunan düzenli ödemeler ve gelirler (son 200
     * gün): kural olarak eklenmesi önerilir. Mevcut bir kuralın kapsadığı
     * seriler listelenmez.
     */
    public function suggestions(Request $request, RecurringSuggestions $suggestions): JsonResponse
    {
        return response()->json([
            'data' => RecurringSuggestionResource::collection($suggestions->open($request->user()->id)),
        ]);
    }

    /** Öneriyi tek tıkla kurala çevirir (ADR 0027); bkz. RecurringSuggestions::accept. */
    public function accept(Request $request, string $key, RecurringSuggestions $suggestions): JsonResponse
    {
        $rule = $suggestions->accept($request->user()->id, $key);
        if ($rule === null) {
            return response()->json(['message' => __('Öneri artık geçerli değil.')], 404);
        }

        return response()->json([
            'message' => __('Düzenli işlem eklendi.'),
            'data' => new RecurringRuleResource($rule->load('account', 'category')),
        ], 201);
    }

    /** Öneriyi gizler; seri bir daha önerilmez ve bildirilmez. */
    public function dismiss(Request $request, string $key, RecurringSuggestions $suggestions): JsonResponse
    {
        if (! $suggestions->dismiss($request->user()->id, $key)) {
            return response()->json(['message' => __('Öneri artık geçerli değil.')], 404);
        }

        return response()->json(['message' => __('Öneri gizlendi.')]);
    }

    /** Başlangıcı bugün ya da geçmişte olan tekrarlar hemen işlem olarak yazılır. */
    public function store(StoreRecurringRuleRequest $request, SaveRecurringRule $save): JsonResponse
    {
        $rule = $save->create($request->user()->id, $request->validated());

        return response()->json([
            'message' => __('Düzenli işlem eklendi.'),
            'data' => new RecurringRuleResource($rule->load('account', 'category')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }

        return response()->json(['data' => new RecurringRuleResource($rule->load('account', 'category'))]);
    }

    /** Takvim (sıklık, aralık, başlangıç) değiştirilemez. `paused: true/false` durdurur ya da sürdürür. */
    public function update(UpdateRecurringRuleRequest $request, int $id, SaveRecurringRule $save): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }
        Gate::authorize('update', $rule);

        $rule = $save->update($rule, $request->validated());

        return response()->json([
            'message' => __('Düzenli işlem güncellendi.'),
            'data' => new RecurringRuleResource($rule->load('account', 'category')),
        ]);
    }

    /** Kural silinir; daha önce yazılmış işlemler yerinde kalır. */
    public function destroy(int $id, SaveRecurringRule $save): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }
        Gate::authorize('delete', $rule);

        $save->delete($rule);

        return response()->json(['message' => __('Düzenli işlem silindi.')]);
    }

    /** Günü gelmiş, gerçek tutarı beklenen faturalar (`amount_varies` kuralları); en eskisi önce. */
    public function pending(Request $request): JsonResponse
    {
        return response()->json(['data' => RecurringPendingResource::collection(RecurringPending::open($request->user()->id)->get())]);
    }

    /**
     * Bekleyen faturayı ya da kuralın sıradaki tekrarını (`next_run_on`) gerçek tutarla işlem
     * olarak yazar. Tekrar daha önce kapandıysa 409 `occurrence_settled` döner.
     */
    public function pay(PayOccurrenceRequest $request, int $id, string $date, SettleOccurrence $settle): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule || BusinessDate::parseStrict($date) === null) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }
        Gate::authorize('update', $rule);
        $transaction = $settle->pay($rule->user_id, $rule->id, $date, (string) $request->validated('amount'), $request->validated('date') ?? $date);

        return response()->json([
            'message' => __('Ödeme kaydedildi.'),
            'data' => new TransactionResource($transaction),
        ], 201);
    }

    /** Bu dönem ödeme yok: tekrar işlem yazılmadan kapanır. */
    public function skip(int $id, string $date, SettleOccurrence $settle): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule || BusinessDate::parseStrict($date) === null) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }
        Gate::authorize('update', $rule);
        $settle->skip($rule->user_id, $rule->id, $date);

        return response()->json(['message' => __('Tekrar atlandı.')]);
    }

    /** Başkasına ait kural da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?RecurringRule
    {
        return RecurringRule::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
