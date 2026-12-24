<?php

namespace App\Http\Controllers\Api\Debt;

use App\Http\Controllers\Controller;
use App\Http\Requests\Debt\PayDebtRequest;
use App\Http\Requests\Debt\StoreDebtRequest;
use App\Http\Requests\Debt\UpdateDebtRequest;
use App\Http\Resources\Debt\PersonalDebtResource;
use App\Http\Resources\Debt\PersonalDebtTotalResource;
use App\Models\PersonalDebt;
use App\Services\Debts\PersonalDebts;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Kişilerle borç ve alacak (ADR 0043). Hesaba yazılan para transferdir; gelir ve gider sayılmaz. */
class PersonalDebtController extends Controller
{
    public function __construct(private PersonalDebts $debts) {}

    /** Geri ödeme günü yakın olan önce. `meta.totals`: bitmemişlerin para birimi başına kalanı; birimler toplanmaz. */
    public function index(Request $request): JsonResponse
    {
        $debts = PersonalDebt::with('payments')
            ->where('user_id', $request->user()->id)
            ->orderByRaw('due_on IS NULL')
            ->orderBy('due_on')
            ->orderByDesc('opened_on')
            ->orderByDesc('id')
            ->get();
        $totals = PersonalDebts::totals($debts);
        ksort($totals);

        return response()->json([
            'data' => PersonalDebtResource::collection($debts),
            'meta' => ['totals' => PersonalDebtTotalResource::collection(
                array_map(fn (string $currency, array $t) => ['currency' => $currency, ...$t], array_keys($totals), $totals),
            )],
        ]);
    }

    /** `account_id` verilirse para o hesaptan çıkar ya da hesaba girer. `Idempotency-Key` desteklenir. */
    public function store(StoreDebtRequest $request): JsonResponse
    {
        $debt = $this->debts->create((int) $request->user()->id, $request->newDebt(), $request->accountId());

        return response()->json([
            'message' => __('Borç kaydı eklendi.'),
            'data' => new PersonalDebtResource($debt->load('payments')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $debt = $this->find($id);
        if (! $debt) {
            return $this->notFound('Borç kaydı bulunamadı.');
        }
        Gate::authorize('view', $debt);

        return response()->json(['data' => new PersonalDebtResource($debt)]);
    }

    /** Kişi, geri ödeme günü ve not. Gönderilmeyen alan değişmez; tutar değişmez. */
    public function update(UpdateDebtRequest $request, int $id): JsonResponse
    {
        $debt = $this->find($id);
        if (! $debt) {
            return $this->notFound('Borç kaydı bulunamadı.');
        }
        Gate::authorize('update', $debt);

        $this->debts->update($debt, $request->details($debt));

        return response()->json([
            'message' => __('Borç kaydı güncellendi.'),
            'data' => new PersonalDebtResource($debt->refresh()),
        ]);
    }

    /**
     * Borcu, ödemelerini ve hepsinin hesap hareketlerini siler; hesap bakiyeleri
     * geri döner. Hareketin hesabı arşivdeyse 422.
     *
     * @throws ValidationException
     */
    public function destroy(int $id): JsonResponse
    {
        $debt = $this->find($id);
        if (! $debt) {
            return $this->notFound('Borç kaydı bulunamadı.');
        }
        Gate::authorize('delete', $debt);

        $this->debts->delete($debt);

        return response()->json(['message' => __('Borç kaydı silindi.')]);
    }

    /** Geri ödeme yazar; kalandan fazlası 422 alır. `Idempotency-Key` desteklenir. */
    public function pay(PayDebtRequest $request, int $id): JsonResponse
    {
        $debt = $this->find($id);
        if (! $debt) {
            return $this->notFound('Borç kaydı bulunamadı.');
        }
        Gate::authorize('update', $debt);

        $this->debts->pay($debt, $request->minor(), (string) $request->validated('paid_on'), $request->accountId());

        return response()->json([
            'message' => __('Ödeme yazıldı.'),
            'data' => new PersonalDebtResource($debt->refresh()),
        ], 201);
    }

    /**
     * Geri ödemeyi ve hesap hareketini siler. Hesap arşivdeyse 422.
     *
     * @throws ValidationException
     */
    public function destroyPayment(int $id, int $paymentId): JsonResponse
    {
        $debt = $this->find($id);
        $payment = $debt?->payments->firstWhere('id', $paymentId);
        if (! $debt || ! $payment) {
            return $this->notFound('Ödeme bulunamadı.');
        }
        Gate::authorize('update', $debt);

        $this->debts->deletePayment($debt, $payment);

        return response()->json([
            'message' => __('Ödeme silindi.'),
            'data' => new PersonalDebtResource($debt->refresh()),
        ]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?PersonalDebt
    {
        return PersonalDebt::with('payments')->whereKey($id)->where('user_id', auth()->id())->first();
    }
}
