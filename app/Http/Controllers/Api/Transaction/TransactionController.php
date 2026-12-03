<?php

namespace App\Http\Controllers\Api\Transaction;

use App\Http\Controllers\Controller;
use App\Http\Requests\Transaction\StoreTransactionRequest;
use App\Http\Requests\Transaction\UpdateTransactionRequest;
use App\Http\Resources\Transaction\TransactionResource;
use App\Services\TransactionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class TransactionController extends Controller
{
    public function __construct(
        protected TransactionService $transactionService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $filters = $request->only(['type', 'category_id']);
        $transactions = $this->transactionService->getUserTransactions($filters);

        return response()->json([
            'success' => true,
            'data'    => TransactionResource::collection($transactions),
            'meta'    => [
                'current_page' => $transactions->currentPage(),
                'last_page'    => $transactions->lastPage(),
                'total'        => $transactions->total(),
            ],
        ]);
    }

    public function store(StoreTransactionRequest $request): JsonResponse
    {
        $transaction = $this->transactionService->createTransaction($request->validated());

        return response()->json([
            'success' => true,
            'message' => 'İşlem başarıyla eklendi.',
            'data'    => new TransactionResource($transaction->load('category')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (!$transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('view', $transaction);

        return response()->json(['success' => true, 'data' => new TransactionResource($transaction)]);
    }

    public function update(UpdateTransactionRequest $request, int $id): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (!$transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('update', $transaction);

        $this->transactionService->updateTransaction($transaction, $request->validated());

        return response()->json([
            'success' => true,
            'message' => 'İşlem güncellendi.',
            'data'    => new TransactionResource($transaction->load('category')),
        ]);
    }

    public function destroy(int $id): JsonResponse
    {
        $transaction = $this->transactionService->getTransaction($id);
        if (!$transaction) {
            return $this->notFound('İşlem bulunamadı.');
        }
        Gate::authorize('delete', $transaction);

        $this->transactionService->deleteTransaction($transaction);

        return response()->json(['success' => true, 'message' => 'İşlem silindi.']);
    }
}
