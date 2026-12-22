<?php

namespace App\Http\Controllers\Api\Recurring;

use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Resources\Recurring\SubscriptionResource;
use App\Services\Planning\Subscriptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
}
