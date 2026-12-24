<?php

namespace App\Http\Controllers\Api\AuditLog;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLog\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Kullanıcının kendi finansal kayıtlarındaki değişikliklerin geçmişi (salt okunur). */
class AuditLogController extends Controller
{
    /** En yeni önce. `?subject_type=transaction&subject_id=12` ile tek kaydın geçmişi. */
    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'subject_type' => ['nullable', Rule::in(AuditLog::SUBJECTS)],
            'subject_id' => ['nullable', 'integer', 'required_with:subject_type'],
        ]);

        $logs = AuditLog::where('user_id', $request->user()->id)
            ->when($request->filled('subject_type'), fn ($q) => $q
                ->where('subject_type', $request->string('subject_type'))
                ->where('subject_id', $request->integer('subject_id')))
            ->orderByDesc('id')
            ->paginate(30);

        return response()->json([
            'data' => AuditLogResource::collection($logs),
            'meta' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }
}
