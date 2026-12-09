<?php

namespace App\Http\Controllers\Api\Inflation;

use App\Domain\Inflation\CpiGroup;
use App\Http\Controllers\Controller;
use App\Http\Requests\Inflation\UpdateCategoryGroupRequest;
use App\Http\Resources\Inflation\InflationResource;
use App\Models\Category;
use App\Services\Inflation\InflationCalculator;
use App\Support\BusinessDate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Kişisel enflasyon, alım gücü ve enflasyonlu plan (ADR 0028). */
class InflationController extends Controller
{
    /**
     * Son 12 ayda (genel TÜFE'nin son ayına kadar) kullanıcının harcama
     * ağırlıklarıyla enflasyonu, resmî TÜFE ile karşılaştırma, grup katkıları,
     * alım gücü ve plan önerileri. Yalnızca ana para birimindeki işlemler.
     */
    public function show(Request $request, InflationCalculator $calculator): JsonResponse
    {
        $user = $request->user();
        $currency = (string) ($user->currency ?: 'TRY');

        return response()->json([
            'data' => new InflationResource($calculator->profile($user->id, $currency, BusinessDate::today()), $currency),
        ]);
    }

    /**
     * Kategorinin TÜFE grubunu seçer. `cpi_group: null` seçimi siler; kategori
     * yeniden adından tahmin edilir. Başka kullanıcının kategorisi 404 döner.
     */
    public function updateCategory(UpdateCategoryGroupRequest $request, int $category): JsonResponse
    {
        $user = $request->user();
        $model = Category::query()
            ->whereKey($category)
            ->where(fn (Builder $q) => $q->where('user_id', $user->id)->orWhere('is_default', true))
            ->firstOrFail();

        $group = $request->validated('cpi_group');
        if ($group === null) {
            DB::table('category_cpi_groups')->where('user_id', $user->id)->where('category_id', $model->id)->delete();
        } else {
            DB::table('category_cpi_groups')->upsert(
                [['user_id' => $user->id, 'category_id' => $model->id, 'cpi_group' => CpiGroup::from($group)->value, 'created_at' => now(), 'updated_at' => now()]],
                ['user_id', 'category_id'],
                ['cpi_group', 'updated_at'],
            );
        }

        return response()->json(['data' => [
            'category_id' => (int) $model->id,
            /** Seçilen grup; seçim silindiyse null. */
            'cpi_group' => $group === null ? null : CpiGroup::from((string) $group)->value,
        ]]);
    }
}
