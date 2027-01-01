<?php

namespace App\Http\Controllers\Api\Rent;

use App\Http\Controllers\Controller;
use App\Http\Requests\Rent\SaveRentExpenseRequest;
use App\Http\Requests\Rent\SaveRentTotalRequest;
use App\Http\Requests\Web\SaveRentalHomeForm;
use App\Http\Requests\Web\SaveRentTaxAnswersForm;
use App\Http\Resources\Rent\RentTaxResource;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\RentTaxAnswer;
use App\Services\Rents\RentTaxReport;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Kira beyanı hazırlığı: yıllık konut kirası, giderler ve vergi tahmini (ADR 0091, 0092). Beyanname göndermez. */
class RentTaxController extends Controller
{
    /** `year` gönderilmezse beyan edilecek yıl: mart sonuna dek geçen yıl, sonra bu yıl. */
    public function show(Request $request): JsonResponse
    {
        $request->validate(['year' => ['sometimes', ...RentTaxReport::yearRules()]]);
        $today = BusinessDate::today();

        return response()->json(['data' => new RentTaxResource(RentTaxReport::of((int) $request->user()->id, $request->integer('year', RentTaxReport::defaultYear($today)), $today))]);
    }

    /** Evin kirasının okunabileceği düzenli gelirler ve kategoriler; adında kira geçenler önce. */
    public function sources(Request $request): JsonResponse
    {
        ['rules' => $rules, 'categories' => $categories] = RentTaxReport::sources((int) $request->user()->id);

        return response()->json([
            /** @var list<array{source: string, kind: 'rule'|'category', name: string}> `source` ev kaydında gönderilir. */
            'data' => [
                ...$rules->map(fn ($r) => ['source' => 'rule:'.$r->id, 'kind' => 'rule', 'name' => $r->description ?: ($r->category->name ?? '—')]),
                ...$categories->map(fn ($c) => ['source' => 'category:'.$c->id, 'kind' => 'category', 'name' => $c->name]),
            ],
        ]);
    }

    /** İstisna sorularının yanıtları; yıl başına bir kez tutulur. */
    public function answers(SaveRentTaxAnswersForm $request): JsonResponse
    {
        $data = $request->validated();
        RentTaxAnswer::updateOrCreate(['user_id' => $request->user()->id, 'year' => (int) $data['year']], $data);

        return response()->json(['message' => __('rentTax.toast.answered')]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function storeHome(SaveRentalHomeForm $request): JsonResponse
    {
        $home = RentalHome::create(['user_id' => $request->user()->id, ...$request->home()]);

        return response()->json(['message' => __('rentTax.toast.added'), 'data' => ['id' => (int) $home->id]], 201);
    }

    public function updateHome(SaveRentalHomeForm $request, int $home): JsonResponse
    {
        $model = $this->home($home);
        if (! $model) {
            return $this->notFound('Ev bulunamadı.');
        }
        Gate::authorize('update', $model);
        $model->update($request->home());

        return response()->json(['message' => __('rentTax.toast.updated')]);
    }

    /** Yılın toplamını elle yazar; `total` null ise kayıtlara döner. */
    public function total(SaveRentTotalRequest $request, int $home): JsonResponse
    {
        $model = $this->home($home);
        if (! $model) {
            return $this->notFound('Ev bulunamadı.');
        }
        Gate::authorize('update', $model);
        $minor = $request->minor();
        $model->setTotal((int) $request->validated('year'), $minor);

        return response()->json(['message' => __($minor === null ? 'rentTax.toast.totalCleared' : 'rentTax.toast.totalSaved')]);
    }

    /** Evin elle yazılan toplamları ve giderleri de silinir; gelir ve gider işlemleri durur. */
    public function destroyHome(int $home): JsonResponse
    {
        $model = $this->home($home);
        if (! $model) {
            return $this->notFound('Ev bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('rentTax.toast.deleted')]);
    }

    /** `Idempotency-Key` desteklenir. Tutar kopyadır: işlem sonradan değişirse gider değişmez. */
    public function storeExpense(SaveRentExpenseRequest $request): JsonResponse
    {
        $expense = RentalHomeExpense::create(['user_id' => $request->user()->id, ...$request->expense()]);

        return response()->json(['message' => __('rentTax.toast.expenseAdded'), 'data' => ['id' => (int) $expense->id]], 201);
    }

    /** İşlem kaydı durur. */
    public function destroyExpense(Request $request, int $expense): JsonResponse
    {
        $model = RentalHomeExpense::whereKey($expense)->where('user_id', $request->user()->id)->first();
        if (! $model) {
            return $this->notFound('Gider bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return response()->json(['message' => __('rentTax.toast.expenseDeleted')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function home(int $id): ?RentalHome
    {
        return RentalHome::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
