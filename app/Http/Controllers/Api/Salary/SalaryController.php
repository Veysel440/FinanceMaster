<?php

namespace App\Http\Controllers\Api\Salary;

use App\Actions\Salary\ApplySalary;
use App\Http\Controllers\Controller;
use App\Http\Requests\Salary\ApplySalaryRequest;
use App\Http\Requests\Salary\LinkSalaryRequest;
use App\Http\Requests\Salary\SaveSalaryEntryRequest;
use App\Http\Resources\Salary\SalaryResource;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Services\Salary\SalaryReport;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Maaş ve vergi dilimi (ADR 0100, 0101): brüt maaştan bu yılın aylık neti. Gelir kaydı açmaz. */
class SalaryController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return $this->report($request);
    }

    /** Aynı ayın aynı türdeki kaydı varsa değişir. */
    public function save(SaveSalaryEntryRequest $request): JsonResponse
    {
        $request->save();

        return $this->report($request, 'salary.saved');
    }

    public function destroy(Request $request, int $entry): JsonResponse
    {
        // Başkasına ait kayıt da "bulunamadı" döner; varlığı sızdırılmaz.
        $model = SalaryEntry::whereKey($entry)->where('user_id', $request->user()->id)->first();
        if (! $model) {
            return $this->notFound('Maaş kaydı bulunamadı.');
        }
        Gate::authorize('delete', $model);
        $model->delete();

        return $this->report($request, 'salary.deleted');
    }

    /** Maaşı düzenli gelire bağlar: tahminler hesaplanan neti kullanır, gelirin tutarı değişmez. */
    public function link(LinkSalaryRequest $request): JsonResponse
    {
        $request->save();

        return $this->report($request, 'salary.link.linked');
    }

    /** Düzenli gelir silinmez. */
    public function unlink(Request $request): JsonResponse
    {
        SalaryLink::where('user_id', $request->user()->id)->delete();

        return $this->report($request, 'salary.link.unlinked');
    }

    /**
     * Kullanıcının gördüğü neti düzenli gelire yazar. Ödeme günü ya da tutar o arada değiştiyse yazılmaz:
     * 409 `salary_changed`. `Idempotency-Key` desteklenir.
     */
    public function apply(ApplySalaryRequest $request, ApplySalary $apply): JsonResponse
    {
        $link = SalaryLink::where('user_id', $request->user()->id)->first();
        if (! $link) {
            return $this->notFound('Maaş kaydı bulunamadı.');
        }
        $apply->handle($link, (string) $request->validated('on'), (string) $request->validated('amount'));

        return $this->report($request, 'salary.link.applied');
    }

    private function report(Request $request, ?string $message = null): JsonResponse
    {
        $data = new SalaryResource(SalaryReport::for((int) $request->user()->id));

        return response()->json($message === null ? ['data' => $data] : ['message' => __($message), 'data' => $data]);
    }
}
