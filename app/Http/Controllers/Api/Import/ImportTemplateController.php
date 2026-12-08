<?php

namespace App\Http\Controllers\Api\Import;

use App\Http\Controllers\Controller;
use App\Http\Resources\Import\ImportTemplateResource;
use App\Models\ImportTemplate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Öğrenilmiş ekstre şablonları (ADR 0020). Şablonlar içe aktarmayla
 * kendiliğinden oluşur; burada yalnızca listelenir ve silinir.
 */
class ImportTemplateController extends Controller
{
    /** Kullanıcının şablonları, en son kullanılan önce (en fazla 50). */
    public function index(): AnonymousResourceCollection
    {
        $templates = ImportTemplate::where('user_id', auth()->id())
            ->orderByDesc('last_used_at')->orderByDesc('id')
            ->get();

        return ImportTemplateResource::collection($templates);
    }

    /** Şablonu siler; aynı bankanın sonraki dosyası yeniden tahminle açılır. */
    public function destroy(int $id): JsonResponse
    {
        ImportTemplate::where('user_id', auth()->id())->whereKey($id)->firstOrFail()->delete();

        return response()->json(null, 204);
    }
}
