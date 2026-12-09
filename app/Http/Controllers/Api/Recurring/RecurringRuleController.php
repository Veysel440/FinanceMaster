<?php

namespace App\Http\Controllers\Api\Recurring;

use App\Actions\Recurring\SaveRecurringRule;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recurring\StoreRecurringRuleRequest;
use App\Http\Requests\Recurring\UpdateRecurringRuleRequest;
use App\Http\Resources\Recurring\RecurringRuleResource;
use App\Http\Resources\Recurring\RecurringSuggestionResource;
use App\Models\RecurringRule;
use App\Models\User;
use App\Services\Planning\RecurringDetector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Tekrarlayan gelir/gider kuralları. Tekrarlar her gün zamanlayıcıyla
 * (`finance:generate-recurring`) işlem olarak yazılır.
 */
class RecurringRuleController extends Controller
{
    /** Kullanıcının tüm kuralları: çalışanlar önce, sıradaki tarihe göre. */
    public function index(Request $request): JsonResponse
    {
        $rules = RecurringRule::with('account', 'category')
            ->where('user_id', $request->user()->id)
            ->orderByRaw('paused_at IS NOT NULL')
            ->orderByRaw('next_run_on IS NULL')
            ->orderBy('next_run_on')
            ->get();

        return response()->json(['data' => RecurringRuleResource::collection($rules)]);
    }

    /**
     * Elle girilmiş kayıtlarda bulunan düzenli ödemeler ve gelirler (son 200
     * gün): kural olarak eklenmesi önerilir. Mevcut bir kuralın kapsadığı
     * seriler listelenmez.
     */
    public function suggestions(Request $request, RecurringDetector $detector): JsonResponse
    {
        return response()->json([
            'data' => RecurringSuggestionResource::collection($this->openSuggestions($request->user()->id, $detector)),
        ]);
    }

    /**
     * Öneriyi tek tıkla kurala çevirir (ADR 0027). Öneri sunucuda yeniden
     * hesaplanır: istemciden yalnızca seri anahtarı alınır, tutar ve hesap
     * kayıtlardan gelir. İlk tekrar, bir sonraki beklenen gündür.
     */
    public function accept(Request $request, string $key, RecurringDetector $detector, SaveRecurringRule $save): JsonResponse
    {
        $userId = $request->user()->id;
        // Kullanıcı satırı kilitlenir ve öneri kilit altında yeniden hesaplanır:
        // eşzamanlı iki tık aynı seriden iki kural açamaz (ikincisi seriyi kapsanmış bulur).
        $rule = DB::transaction(function () use ($userId, $key, $detector, $save) {
            User::whereKey($userId)->lockForUpdate()->first();
            $s = $this->suggestion($userId, $key, $detector);

            return $s === null ? null : $save->create($userId, [
                'account_id' => $s['account_id'],
                'category_id' => $s['category_id'],
                'type' => $s['type'],
                'amount' => Money::ofMinor($s['amount_minor'], Currency::from($s['currency']))->toDecimal(),
                'description' => Str::limit($s['description'], 255, ''),
                'frequency' => $s['frequency'],
                'interval' => 1,
                'start_date' => $s['next_date'],
            ]);
        });
        if ($rule === null) {
            return response()->json(['message' => 'Öneri artık geçerli değil.'], 404);
        }

        return response()->json([
            'message' => 'Düzenli işlem eklendi.',
            'data' => new RecurringRuleResource($rule->load('account', 'category')),
        ], 201);
    }

    /** Öneriyi gizler; seri bir daha önerilmez ve bildirilmez. */
    public function dismiss(Request $request, string $key, RecurringDetector $detector): JsonResponse
    {
        $userId = $request->user()->id;
        if ($this->suggestion($userId, $key, $detector) === null) {
            return response()->json(['message' => 'Öneri artık geçerli değil.'], 404);
        }
        DB::table('recurring_suggestion_notices')->upsert(
            [['user_id' => $userId, 'series_key' => $key, 'dismissed_at' => now(), 'created_at' => now()]],
            ['user_id', 'series_key'],
            ['dismissed_at'],
        );

        return response()->json(['message' => 'Öneri gizlendi.']);
    }

    /**
     * Gizlenmemiş öneriler.
     *
     * @return list<array<string, mixed>>
     */
    private function openSuggestions(int $userId, RecurringDetector $detector): array
    {
        $found = $detector->detect($userId);
        if ($found === []) {
            return [];
        }
        $hidden = DB::table('recurring_suggestion_notices')->where('user_id', $userId)
            ->whereIn('series_key', array_column($found, 'key'))
            ->whereNotNull('dismissed_at')
            ->pluck('series_key')->flip();

        return array_values(array_filter($found, fn (array $s) => ! $hidden->has($s['key'])));
    }

    /** @return array<string, mixed>|null */
    private function suggestion(int $userId, string $key, RecurringDetector $detector): ?array
    {
        foreach ($this->openSuggestions($userId, $detector) as $s) {
            if (hash_equals($s['key'], $key)) {
                return $s;
            }
        }

        return null;
    }

    /** Başlangıcı bugün ya da geçmişte olan tekrarlar hemen işlem olarak yazılır. */
    public function store(StoreRecurringRuleRequest $request, SaveRecurringRule $save): JsonResponse
    {
        $rule = $save->create($request->user()->id, $request->validated());

        return response()->json([
            'message' => 'Düzenli işlem eklendi.',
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
            'message' => 'Düzenli işlem güncellendi.',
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

        return response()->json(['message' => 'Düzenli işlem silindi.']);
    }

    /** Başkasına ait kural da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?RecurringRule
    {
        return RecurringRule::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
