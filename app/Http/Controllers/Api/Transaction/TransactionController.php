<?php

namespace App\Http\Controllers\Api\Transaction;

use App\Actions\Transactions\DeleteTransaction;
use App\Actions\Transactions\ReverseTransaction;
use App\Actions\Transactions\SaveTransactionWithFuel;
use App\Exceptions\DepositManaged;
use App\Exceptions\InstallmentManaged;
use App\Exceptions\LoanManaged;
use App\Exceptions\ReversalConflict;
use App\Exceptions\ZakatManaged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\IndexTransactionRequest;
use App\Http\Requests\Transaction\RefundTransactionRequest;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\Transaction\TransactionResource;
use App\Models\Transaction;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class TransactionController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    /** En yeni önce, 10/sayfa. Filtreler: tür, kategori, hesap, proje, metin araması (`q`) ve tarih aralığı (`from`, `to`). */
    public function index(IndexTransactionRequest $request): JsonResponse
    {
        $filters = $request->safe()->only(['type', 'category_id', 'account_id', 'project_id', 'without_project', 'q', 'from', 'to', 'per_page']);
        $transactions = $this->transactionService->getUserTransactions($filters);

        return response()->json([
            'data' => TransactionResource::collection($transactions),
            'meta' => [
                'current_page' => $transactions->currentPage(),
                'last_page' => $transactions->lastPage(),
                'per_page' => $transactions->perPage(),
                'total' => $transactions->total(),
            ],
        ]);
    }

    /**
     * `account_id` verilmezse işlem kullanıcının varsayılan (en eski aktif) hesabına yazılır.
     * Aynı isteğin tekrarına karşı isteğe bağlı `Idempotency-Key` başlığı desteklenir.
     */
    public function store(StoreTransactionRequest $request, SaveTransactionWithFuel $save): JsonResponse
    {
        $transaction = $save->create($request->user()->id, $request->transactionData(), $request->fuel());

        return response()->json([
            'message' => __('İşlem başarıyla eklendi.'),
            'data' => new TransactionResource($transaction->load('category', 'account', 'splits.category', 'fuel')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (! $transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('view', $transaction);

        return response()->json(['data' => new TransactionResource($transaction)]);
    }

    public function update(UpdateTransactionRequest $request, int $id, SaveTransactionWithFuel $save): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (! $transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('update', $transaction);

        $save->update($transaction, $request->transactionData(), $request->has('fuel_vehicle_id') ? $request->fuel() : false);

        return response()->json([
            'message' => __('İşlem güncellendi.'),
            'data' => new TransactionResource($transaction->load('category', 'account', 'splits.category', 'fuel')),
        ]);
    }

    /**
     * Harcamanın tümünü ya da bir bölümünü iade eder: harcama değişmez, iade gününe eksi tutarlı
     * bir gider yazılır (ADR 0071). İade gelir olarak kayıtlıysa `income_transaction_id` verilir ve o kayıt çevrilir.
     *
     * @throws InstallmentManaged|LoanManaged|DepositManaged|ZakatManaged|ReversalConflict
     */
    public function refund(RefundTransactionRequest $request, int $id, ReverseTransaction $reverse): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (! $transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('update', $transaction);

        $refund = $reverse->refund($transaction, $request->validated());

        return response()->json([
            'message' => __('İade kaydedildi.'),
            'data' => new TransactionResource($refund->load('category', 'account', 'splits.category', 'fuel')),
        ], 201);
    }

    /**
     * Harcamanın iadesi olabilecek gelirler (en çok 20): tutarı kalana eşit olan önce, sonra yeniden eskiye.
     * Seçilen, iade isteğinde `income_transaction_id` olarak gönderilir. İade edilemeyen işlemde boş döner.
     */
    public function refundIncomes(int $id): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (! $transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('view', $transaction);
        $incomes = $transaction->isRefundable() ? ReverseTransaction::incomesFor($transaction)->all() : [];

        return response()->json([
            /** @var list<array{id: int, date: string, amount: string, description: string|null}> */
            'data' => array_map(fn (Transaction $income) => [
                'id' => $income->id,
                'date' => $income->date->format('Y-m-d'),
                'amount' => $income->amount->toDecimal(),
                'description' => $income->description,
            ], $incomes),
        ]);
    }

    /** @throws InstallmentManaged|LoanManaged|DepositManaged|ZakatManaged|ReversalConflict */
    public function destroy(int $id, DeleteTransaction $delete): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (! $transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('delete', $transaction);
        if (($managed = $transaction->managedBy()) !== null) {
            // Taksit ya da kredi faizi planın parçasıdır; oradan yönetilir.
            throw $managed;
        }

        $delete->handle($transaction);

        return response()->json(['message' => __('İşlem silindi.')]);
    }
}
