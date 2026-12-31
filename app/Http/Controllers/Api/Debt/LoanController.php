<?php

namespace App\Http\Controllers\Api\Debt;

use App\Http\Controllers\Controller;
use App\Http\Requests\Debt\ExtraLoanPaymentRequest;
use App\Http\Requests\Debt\LoanPaymentRequest;
use App\Http\Requests\Debt\PayoffRequest;
use App\Http\Requests\Debt\StoreLoanRequest;
use App\Http\Requests\Debt\UpdateLoanRequest;
use App\Http\Resources\Debt\LoanPayoffResource;
use App\Http\Resources\Debt\LoanResource;
use App\Http\Resources\Debt\LoanTotalResource;
use App\Models\Loan;
use App\Services\CategoryService;
use App\Services\Debts\LoanPayoff;
use App\Services\Debts\Loans;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Banka kredileri (ADR 0043). Taksitler her gün zamanlayıcıyla
 * (`finance:post-loans`) yazılır: anapara payı hesaptan transferle, faiz payı
 * gider olarak çıkar.
 */
class LoanController extends Controller
{
    public function __construct(private Loans $loans) {}

    /** Açık krediler önce, sıradaki taksite göre. `meta.totals`: açık kredilerin para birimi başına toplamı; birimler toplanmaz. */
    public function index(Request $request): JsonResponse
    {
        $loans = Loan::with('account', 'category')
            ->where('user_id', $request->user()->id)
            ->orderByRaw('closed_on IS NOT NULL')
            ->orderBy('next_due_on')
            ->orderByDesc('closed_on')
            ->orderBy('id')
            ->get();
        $totals = Loans::totals($loans);
        ksort($totals);

        return response()->json([
            'data' => LoanResource::collection($loans),
            'meta' => ['totals' => LoanTotalResource::collection(
                array_map(fn (string $currency, array $t) => ['currency' => $currency, ...$t], array_keys($totals), $totals),
            )],
        ]);
    }

    /**
     * Günü geçmiş taksitler ödenmiş sayılır (`post_past` ile hesaptan düşülür);
     * bugünkü taksit hemen yazılır. `Idempotency-Key` desteklenir.
     */
    public function store(StoreLoanRequest $request, CategoryService $categories): JsonResponse
    {
        // Kredi reddedilirse onun için açılan kategori de geri alınır.
        $loan = DB::transaction(fn () => $this->loans->create(
            (int) $request->user()->id, $request->newLoan($request->categoryId($categories)),
            $request->optionalId('deposit_account_id'), $request->optionalId('replaces_id'),
        ), Loans::ATTEMPTS);

        return response()->json([
            'message' => __('Kredi eklendi.'),
            'data' => new LoanResource($this->fresh($loan)),
        ], 201);
    }

    /**
     * Kredi, yazılmış ödemeleri ve kalan ödeme planı. `meta.duplicate_rule`: taksitle aynı tutarda
     * süren düzenli gider; bu kredinin taksitiyse iki kez sayılır.
     */
    public function show(int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('view', $loan);
        $rule = Loans::duplicateRule($loan);

        return response()->json([
            'data' => new LoanResource($loan),
            'meta' => [
                /** @var array{id: int, name: string}|null */
                'duplicate_rule' => $rule === null ? null : ['id' => $rule->id, 'name' => $rule->description ?: (string) $rule->category?->name],
            ],
        ]);
    }

    /** Ad, hesap ve kategori; sonraki taksitler için geçerlidir. Gönderilmeyen alan değişmez. */
    public function update(UpdateLoanRequest $request, int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('update', $loan);

        $this->loans->update($loan, $request->details($loan));

        return response()->json([
            'message' => __('Kredi güncellendi.'),
            'data' => new LoanResource($this->fresh($loan)),
        ]);
    }

    /**
     * Krediyi, ödemelerini ve hepsinin hesap hareketlerini siler; hesap bakiyeleri
     * geri döner. Hareketin hesabı arşivdeyse 422.
     *
     * @throws ValidationException
     */
    public function destroy(int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('delete', $loan);

        $this->loans->delete($loan);

        return response()->json(['message' => __('Kredi silindi.')]);
    }

    /**
     * Ara ödeme: tutarın tamamı anaparadan düşer, kalan borç aynı oranla
     * yeniden planlanır. Kalan borcun tamamını karşılayan tutar 422 alır;
     * bunun için `close` kullanılır. `Idempotency-Key` desteklenir.
     */
    public function payExtra(ExtraLoanPaymentRequest $request, int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('update', $loan);

        $this->loans->payExtra($loan, $request->minor(), (string) $request->validated('paid_on'), $request->effect());

        return response()->json([
            'message' => __('Ara ödeme yazıldı.'),
            'data' => new LoanResource($this->fresh($loan)),
        ], 201);
    }

    /**
     * Erken kapama: `amount` bankaya ödenen toplamdır; kalan anaparayı aşan
     * kısmı faiz gideri olarak yazılır. `Idempotency-Key` desteklenir.
     */
    public function close(LoanPaymentRequest $request, int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('update', $loan);

        $this->loans->close($loan, $request->minor(), (string) $request->validated('paid_on'));

        return response()->json([
            'message' => __('Kredi kapatıldı.'),
            'data' => new LoanResource($this->fresh($loan)),
        ]);
    }

    /**
     * Son kayıt ara ödeme ya da erken kapamaysa geri alır; plan ve hesap eski
     * hâline döner. Tekrarı bir önceki ödemeyi de geri alabilir: `Idempotency-Key`
     * gönderilmelidir. Geri alınacak kayıt yoksa 422.
     *
     * @throws ValidationException
     */
    public function undo(int $id): JsonResponse
    {
        $loan = $this->find($id);
        if (! $loan) {
            return $this->notFound('Kredi bulunamadı.');
        }
        Gate::authorize('update', $loan);

        $this->loans->undo($loan);

        return response()->json([
            'message' => __('Son ödeme geri alındı.'),
            'data' => new LoanResource($this->fresh($loan)),
        ]);
    }

    /**
     * "Fazladan ödersem?" Açık kredilere fazladan para ayrılırsa ne kadar erken
     * biter, ne kadar faizden kurtulunur? Hesaplar, hiçbir şey kaydetmez.
     *
     * @throws ValidationException
     */
    public function payoff(PayoffRequest $request, LoanPayoff $payoff): JsonResponse
    {
        $currency = (string) $request->validated('currency');
        $loans = Loan::where('user_id', $request->user()->id)->where('currency', $currency)->whereNotNull('next_due_on')->orderBy('next_due_on')->orderBy('id')->get();
        if ($loans->isEmpty()) {
            throw ValidationException::withMessages(['currency' => __('debts.payoff.noLoans')]);
        }

        return response()->json(['data' => new LoanPayoffResource([
            'currency' => $currency, ...$payoff->run($loans, $request->minor('monthly'), $request->minor('once')),
        ])]);
    }

    /** Başkasına ait kredi de "bulunamadı" döner; varlığı sızdırılmaz. */
    private function find(int $id): ?Loan
    {
        return Loan::with('payments', 'account', 'category')->whereKey($id)->where('user_id', auth()->id())->first();
    }

    /** Servis kilitli kopyayı değiştirir; yanıt kaydın son hâlinden üretilir. */
    private function fresh(Loan $loan): Loan
    {
        return Loan::with('payments', 'account', 'category')->findOrFail($loan->id);
    }
}
