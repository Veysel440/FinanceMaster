<?php

namespace App\Http\Controllers\Api\Account;

use App\Http\Controllers\Controller;
use App\Http\Requests\Account\StoreAccountRequest;
use App\Http\Requests\Account\UpdateAccountRequest;
use App\Http\Resources\Account\AccountResource;
use App\Services\AccountService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountController extends Controller
{
    public function __construct(
        protected AccountService $accounts,
    ) {}

    /** Hesaplar ve hesaplanmış bakiyeleri. Arşivlenenler için `?archived=1`. */
    public function index(Request $request): JsonResponse
    {
        $accounts = $this->accounts->listFor($request->user()->id, $request->boolean('archived'));

        return response()->json(['data' => AccountResource::collection($accounts)]);
    }

    public function store(StoreAccountRequest $request): JsonResponse
    {
        $account = $this->accounts->create($request->user()->id, $request->validated());
        $this->accounts->attachBalances(new Collection([$account]));

        return response()->json([
            'message' => __('Hesap eklendi.'),
            'data' => new AccountResource($account),
        ], 201);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $account = $this->accounts->findFor($request->user()->id, $id);
        if (! $account) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('view', $account);

        return response()->json(['data' => new AccountResource($account)]);
    }

    public function update(UpdateAccountRequest $request, int $id): JsonResponse
    {
        $account = $this->accounts->findFor($request->user()->id, $id);
        if (! $account) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('update', $account);

        $this->accounts->update($account, $request->validated());
        $account = $this->accounts->findFor($request->user()->id, $id);

        return response()->json([
            'message' => __('Hesap güncellendi.'),
            'data' => new AccountResource($account),
        ]);
    }

    /** Arşivlenen hesabı geri açar; açık hesapta değişiklik yapmaz. */
    public function restore(Request $request, int $id): JsonResponse
    {
        $account = $this->accounts->findFor($request->user()->id, $id);
        if (! $account) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('update', $account);

        $this->accounts->restore($account);

        return response()->json([
            'message' => __('Hesap geri açıldı.'),
            'data' => new AccountResource($this->accounts->findFor($request->user()->id, $id)),
        ]);
    }

    /** Hareketi olan hesap silinmez, arşivlenir; yanıttaki `result` hangisinin olduğunu söyler. */
    public function destroy(Request $request, int $id): JsonResponse
    {
        $account = $this->accounts->findFor($request->user()->id, $id);
        if (! $account) {
            return $this->notFound('Hesap bulunamadı.');
        }
        Gate::authorize('delete', $account);

        $result = $this->accounts->remove($account);

        return response()->json([
            'message' => $result === 'archived'
                ? __('Hesapta hareket olduğu için silinmedi, arşivlendi.')
                : __('Hesap silindi.'),
            /** @var 'archived'|'deleted' */
            'result' => $result,
        ]);
    }
}
