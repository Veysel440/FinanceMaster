<?php

namespace App\Http\Controllers\Api\Rule;

use App\Actions\Rules\SaveTransactionRule;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rule\ApplyTransactionRuleRequest;
use App\Http\Requests\Rule\StoreTransactionRuleRequest;
use App\Http\Requests\Rule\UpdateTransactionRuleRequest;
use App\Http\Resources\Rule\RuleApplyResultResource;
use App\Http\Resources\Rule\TransactionRuleResource;
use App\Models\TransactionRule;
use App\Services\Rules\RuleShadows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Otomatik kategori kuralları (ADR 0019). Kurallar içe aktarma
 * önizlemesinde ve kayıt fişindeki kategori önerisinde kullanılır;
 * istenirse var olan kayıtlara da uygulanır.
 */
class TransactionRuleController extends Controller
{
    /** Kullanıcının bütün kuralları, denenme sırasıyla. */
    public function index(Request $request): JsonResponse
    {
        $rules = TransactionRule::with('account', 'category')
            ->where('user_id', $request->user()->id)
            ->orderBy('priority')->orderBy('id')
            ->get();

        $shadows = RuleShadows::find($rules);

        return response()->json([
            'data' => TransactionRuleResource::collection($rules),
            'meta' => [
                /** @var list<array{rule_id: int, by: string}> Hiç çalışmayacak kurallar: önce denenen `by` adlı kural aynı kayıtları zaten yakalar. */
                'shadowed' => array_map(fn (int $id, TransactionRule $by) => ['rule_id' => $id, 'by' => (string) $by->name], array_keys($shadows), $shadows),
            ],
        ]);
    }

    public function store(StoreTransactionRuleRequest $request, SaveTransactionRule $save): JsonResponse
    {
        $rule = $save->create($request->user()->id, $request->validated());

        return response()->json([
            'message' => __('Kural eklendi.'),
            'data' => new TransactionRuleResource($rule->load('account', 'category')),
        ], 201);
    }

    public function show(int $id): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Kural bulunamadı.');
        }

        return response()->json(['data' => new TransactionRuleResource($rule->load('account', 'category'))]);
    }

    public function update(UpdateTransactionRuleRequest $request, int $id, SaveTransactionRule $save): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Kural bulunamadı.');
        }

        $rule = $save->update($rule, $request->validated());

        return response()->json([
            'message' => __('Kural güncellendi.'),
            'data' => new TransactionRuleResource($rule->load('account', 'category')),
        ]);
    }

    /** Kural silinir; daha önce kategorisi değiştirilen kayıtlar olduğu gibi kalır. */
    public function destroy(int $id, SaveTransactionRule $save): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Kural bulunamadı.');
        }

        $save->delete($rule);

        return response()->json(['message' => __('Kural silindi.')]);
    }

    /**
     * Kuralı var olan kayıtlara uygular (kategori ve varsa temiz açıklama).
     * `dry_run: true` önce kaç kaydın değişeceğini gösterir. Bir seferde en
     * fazla 500 kayıt değişir; `truncated` ise yeniden çalıştırılır.
     */
    public function apply(ApplyTransactionRuleRequest $request, int $id, SaveTransactionRule $save): JsonResponse
    {
        $rule = $this->find($id);
        if (! $rule) {
            return $this->notFound('Kural bulunamadı.');
        }

        $result = $save->apply($rule, $request->boolean('dry_run'));

        return response()->json(['data' => new RuleApplyResultResource($result)]);
    }

    /** Başkasına ait kural da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?TransactionRule
    {
        return TransactionRule::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
