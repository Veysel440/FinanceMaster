<?php

namespace App\Http\Controllers\Api\Deposit;

use App\Domain\Deposit\DepositRules;
use App\Http\Controllers\Controller;
use App\Http\Requests\Deposit\CloseTermDepositRequest;
use App\Http\Requests\Deposit\RenewTermDepositRequest;
use App\Http\Requests\Deposit\SaveTermDepositRequest;
use App\Http\Resources\Deposit\TermDepositResource;
use App\Http\Resources\Planning\Money;
use App\Models\TermDeposit;
use App\Services\Deposits\TermDeposits;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Vadeli hesaplar (ADR 0095, 0096). */
class TermDepositController extends Controller
{
    public function __construct(private TermDeposits $deposits) {}

    /** Sürenler vadesi en yakın olandan, ardından kapananlar son kapanandan başlar. */
    public function index(Request $request): JsonResponse
    {
        ['open' => $open, 'closed' => $closed] = TermDeposit::listOf((int) $request->user()->id);
        $guarantee = DepositRules::guarantee(BusinessDate::today()->year);

        return response()->json([
            'data' => TermDepositResource::collection($open->concat($closed)->load('openTransfer')),
            'meta' => [
                'guarantee' => [
                    /**
                     * Sınırın yılı; bu yılınki bilinmiyorsa bilinen son yıl.
                     *
                     * @var int
                     */
                    'year' => $guarantee['year'],
                    /** Kişi ve banka başına devlet güvencesi, TL. */
                    'limit' => Money::decimal($guarantee['limit'], 'TRY'),
                    /**
                     * Aynı bankadaki TL hesapların vade sonu toplamı sınırı aşanlar.
                     *
                     * @var list<array{bank: string, total: string, over: string}>
                     */
                    'exceeded' => array_map(fn (array $o) => ['bank' => $o['bank'], 'total' => Money::decimal($o['total'], 'TRY'), 'over' => Money::decimal($o['over'], 'TRY')], TermDeposit::overGuarantee($open, $guarantee['limit'])),
                ],
            ],
        ]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(SaveTermDepositRequest $request): JsonResponse
    {
        $deposit = $this->deposits->open((int) $request->user()->id, $request->deposit(), $request->accountId());

        return response()->json(['message' => __('deposit.toast.added'), 'data' => new TermDepositResource($deposit)], 201);
    }

    /** Anapara, gün, banka ya da hesap değişirse hesaptaki karşılığı yeniden yazılır. Kapanan hesap düzeltilemez. */
    public function update(SaveTermDepositRequest $request, int $deposit): JsonResponse
    {
        $model = $this->find($deposit);
        if (! $model) {
            return $this->notFound('Vadeli hesap bulunamadı.');
        }
        Gate::authorize('update', $model);
        $this->deposits->update($model, $request->deposit(), $request->accountId());

        return $this->saved('updated', $model);
    }

    /** Vadesi dolan hesabı kapatır, aynı gün yenisini açar; yanıt yeni hesaptır. `Idempotency-Key` desteklenir. */
    public function renew(RenewTermDepositRequest $request, int $deposit): JsonResponse
    {
        $model = $this->find($deposit);
        if (! $model) {
            return $this->notFound('Vadeli hesap bulunamadı.');
        }
        Gate::authorize('update', $model);
        $next = $this->deposits->renew($model, $request->received(), $request->deposit(), $request->accountId());

        return response()->json(['message' => __('deposit.toast.renewed'), 'data' => new TermDepositResource($next)], 201);
    }

    /** Vade dolunca ya da erken bozunca kapatır; anaparanın üstü gelir yazılır. */
    public function close(CloseTermDepositRequest $request, int $deposit): JsonResponse
    {
        $model = $this->find($deposit);
        if (! $model) {
            return $this->notFound('Vadeli hesap bulunamadı.');
        }
        Gate::authorize('update', $model);
        $this->deposits->close($model, (string) $request->validated('closed_on'), $request->received(), $request->accountId());

        return $this->saved('closed', $model);
    }

    /** Yanlış kapatılan hesabı, kapanırken yazılan kayıtları silerek yeniden açar. */
    public function reopen(int $deposit): JsonResponse
    {
        $model = $this->find($deposit);
        if (! $model) {
            return $this->notFound('Vadeli hesap bulunamadı.');
        }
        Gate::authorize('update', $model);
        $this->deposits->reopen($model);

        return $this->saved('reopened', $model);
    }

    /** Hesaba yazılan transferler ve getiri de silinir. */
    public function destroy(int $deposit): JsonResponse
    {
        $model = $this->find($deposit);
        if (! $model) {
            return $this->notFound('Vadeli hesap bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $this->deposits->delete($model);

        return response()->json(['message' => __('deposit.toast.deleted')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?TermDeposit
    {
        return TermDeposit::whereKey($id)->where('user_id', auth()->id())->first();
    }

    private function saved(string $toast, TermDeposit $deposit): JsonResponse
    {
        return response()->json(['message' => __('deposit.toast.'.$toast), 'data' => new TermDepositResource($deposit->refresh())]);
    }
}
