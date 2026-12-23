<?php

namespace App\Http\Controllers\Api\Recurring;

use App\Actions\Recurring\CancelSubscription;
use App\Actions\Recurring\SaveRecurringRule;
use App\Actions\Recurring\SettleOccurrence;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Requests\Recurring\LinkPaymentRequest;
use App\Http\Requests\Recurring\UpdateSubscriptionDetailRequest;
use App\Http\Resources\Recurring\SubscriptionDetailResource;
use App\Http\Resources\Recurring\SubscriptionResource;
use App\Http\Resources\Recurring\SubscriptionSummaryResource;
use App\Models\RecurringRule;
use App\Models\SubscriptionDetail;
use App\Services\Planning\SubscriptionCenter;
use App\Services\Planning\Subscriptions;
use App\Support\BusinessDate;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class SubscriptionController extends Controller
{
    /**
     * Süren gider kuralları, yıllık yükleri ve fiyat geçmişi (ADR 0055). Zamlı fiyatı kurala
     * yazmak için `PUT recurring-rules/{id}` ile `amount` gönderilir. Durdurulan kural toplama girmez.
     */
    public function index(Request $request): JsonResponse
    {
        $result = Subscriptions::of((int) $request->user()->id);
        $decimal = fn (int $minor, string $currency): string => Money::ofMinor($minor, Currency::from($currency))->toDecimal();

        return response()->json([
            'data' => SubscriptionResource::collection($result['items']),
            'meta' => [
                /** @var list<array{currency: string, monthly: string, yearly: string}> Para birimi başına toplam. */
                'totals' => array_map(fn (string $c, array $t) => ['currency' => $c, 'monthly' => $decimal($t['monthly'], $c), 'yearly' => $decimal($t['yearly'], $c)], array_keys($result['totals']), $result['totals']),
            ],
        ]);
    }

    /** Aylık ve yıllık yük, gelire oran, dağılım, yenilemeler, iptaller ve fatura eşleşmeleri (ADR 0063). */
    public function summary(Request $request, SubscriptionCenter $center): JsonResponse
    {
        return response()->json(['data' => new SubscriptionSummaryResource($center->build((int) $request->user()->id, BusinessDate::today()))]);
    }

    public function updateDetail(UpdateSubscriptionDetailRequest $request, int $recurring_rule): JsonResponse
    {
        return $this->change($request, $recurring_rule, fn (RecurringRule $rule) => SubscriptionDetail::updateOrCreate(['recurring_rule_id' => $rule->id], ['user_id' => $rule->user_id, ...$request->columns()]));
    }

    /** Kuralı durdurur ve iptal gününü yazar. Uygulama sağlayıcıda iptal işlemi yapmaz. */
    public function cancel(Request $request, int $recurring_rule, CancelSubscription $cancel): JsonResponse
    {
        return $this->change($request, $recurring_rule, fn (RecurringRule $rule) => $cancel->handle($rule));
    }

    public function restart(Request $request, int $recurring_rule, SaveRecurringRule $save): JsonResponse
    {
        return $this->change($request, $recurring_rule, fn (RecurringRule $rule) => $save->update($rule, ['paused' => false]));
    }

    /** Elle yazılmış gideri bekleyen faturanın ödemesi yapar; işlemin tutarı ve günü değişmez. */
    public function link(LinkPaymentRequest $request, int $recurring_rule, SettleOccurrence $settle): JsonResponse
    {
        return $this->change($request, $recurring_rule, fn (RecurringRule $rule) => $settle->link($rule->user_id, $rule->id, (string) $request->validated('due_on'), (int) $request->validated('transaction_id')));
    }

    /** @param  Closure(RecurringRule): mixed  $do */
    private function change(Request $request, int $id, Closure $do): JsonResponse
    {
        $rule = RecurringRule::whereKey($id)->where('user_id', $request->user()->id)->where('type', 'expense')->first();
        if ($rule === null) {
            return $this->notFound('Düzenli işlem bulunamadı.');
        }
        Gate::authorize('update', $rule);
        $do($rule);

        return response()->json(['data' => new SubscriptionDetailResource($rule->refresh()->load('detail'))]);
    }
}
