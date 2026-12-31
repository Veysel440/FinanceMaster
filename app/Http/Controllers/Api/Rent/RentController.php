<?php

namespace App\Http\Controllers\Api\Rent;

use App\Actions\Rents\RaiseRent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rent\RaiseRentRequest;
use App\Http\Requests\Rent\TryRentRequest;
use App\Http\Requests\Web\StoreRentForm;
use App\Http\Resources\Rent\RentCandidateResource;
use App\Http\Resources\Rent\RentResource;
use App\Models\Rent;
use App\Services\Rents\Rents;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Kira artışı (ADR 0085, 0088): yenileme günü, yasal tavan ve istenen tutar. */
class RentController extends Controller
{
    public function __construct(private Rents $rents) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['data' => RentResource::collection($this->rents->of((int) $request->user()->id, [], BusinessDate::today()))]);
    }

    /** Kira olarak eklenebilecek düzenli ödemeler: her ay aynı tutarda ödenen TL kayıtlar. Adında kira geçenler önce. */
    public function candidates(Request $request): JsonResponse
    {
        return response()->json(['data' => RentCandidateResource::collection(Rents::candidates((int) $request->user()->id))]);
    }

    /** `Idempotency-Key` desteklenir. */
    public function store(StoreRentForm $request): JsonResponse
    {
        $rent = Rent::createOrFirst(['recurring_rule_id' => (int) $request->validated('recurring_rule_id')], ['user_id' => $request->user()->id, 'started_on' => $request->validated('started_on')]);

        return response()->json(['message' => __('rent.added'), 'data' => new RentResource($this->rents->one($rent, null, BusinessDate::today()))], 201);
    }

    /** İstenen kirayı tavanla karşılaştırır; hiçbir şey kaydetmez. Tutarlar adreste görünmesin diye POST. */
    public function trial(TryRentRequest $request, int $rent): JsonResponse
    {
        $found = $this->find($rent);
        if (! $found) {
            return $this->notFound('Kira bulunamadı.');
        }

        return response()->json(['data' => new RentResource($this->rents->one($found, $request->trial(), BusinessDate::today()))]);
    }

    /**
     * Onaylanan kirayı düzenli ödemeye yazar; kaydedilmiş ödemeler değişmez. Eski dönemin ödemesi
     * bekliyorsa ya da ödeme değiştiyse 409 `rent_not_ready`.
     */
    public function raise(RaiseRentRequest $request, int $rent, RaiseRent $raise): JsonResponse
    {
        $found = $this->find($rent);
        if (! $found) {
            return $this->notFound('Kira bulunamadı.');
        }
        $item = $this->rents->one($found, $request->trial(), BusinessDate::today());
        $raise->handle($found, (string) $request->validated('amount'), $item['current'], $item['renews_on']);

        return response()->json(['message' => __('rent.apply.done'), 'data' => new RentResource($this->rents->one($found->refresh(), null, BusinessDate::today()))]);
    }

    /** Kirayı listeden kaldırır; düzenli ödeme durur. */
    public function destroy(int $rent): JsonResponse
    {
        $found = $this->find($rent);
        if (! $found) {
            return $this->notFound('Kira bulunamadı.');
        }
        $found->delete();

        return response()->json(['message' => __('rent.removed')]);
    }

    /** Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Rent
    {
        return Rent::whereKey($id)->where('user_id', auth()->id())->first();
    }
}
