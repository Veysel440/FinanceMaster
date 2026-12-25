<?php

namespace App\Http\Controllers\Api\Sms;

use App\Actions\Sms\CommitSms;
use App\Http\Controllers\Controller;
use App\Http\Requests\Sms\CommitSmsRequest;
use App\Http\Requests\Sms\PreviewSmsRequest;
use App\Http\Resources\Sms\SmsPatternResource;
use App\Http\Resources\Sms\SmsPreviewItemResource;
use App\Models\SmsPattern;
use App\Services\Sms\SmsPreview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * SMS ile kayıt (ADR 0021): önce önizleme (hiçbir şey yazılmaz, SMS
 * saklanmaz), sonra kullanıcının onayladığı kalemlerin yazılması.
 */
class SmsController extends Controller
{
    /**
     * SMS'leri çözümler: sınıf (harcama, iade, gelen/giden para, iptal…), tutar,
     * kart, tarih, işyeri; kullanıcının hesabına, kategorisine ve kayıtlarına
     * oturtur. Doğrulama kodu SMS'i reddedilir ve içeriğinden hiçbir şey dönmez.
     * Kart ödemesi, ATM çekimi, reddedilen işlem ve bilgi mesajı yok sayılır.
     */
    public function preview(PreviewSmsRequest $request, SmsPreview $preview): JsonResponse
    {
        /** @var list<string> $messages */
        $messages = array_values($request->validated('messages'));
        $asOf = $preview->asOf($request->user()->id); // Önizlemeden önce: arada eklenen kayıt kaçmasın.
        $items = $preview->preview($request->user()->id, $messages);

        return response()->json(['data' => ['as_of' => $asOf, 'items' => SmsPreviewItemResource::collection($items)]]);
    }

    /**
     * Onaylanan kalemleri yazar; tamamı tek işlemdedir. `Idempotency-Key` başlığı
     * zorunludur. Aynı SMS ikinci kez kaydedilemez. Kullanılan eşleme kalıp
     * olarak öğrenilir; aynı bankanın sonraki SMS'i tahminsiz okunur. `as_of` verilir ve
     * önizlemeden sonra aynı kayıt eklenmişse hiçbir şey yazılmaz: 422, `items.k.as_of`.
     */
    public function commit(CommitSmsRequest $request, CommitSms $commit): JsonResponse
    {
        /** @var list<array<string, mixed>> $items */
        $items = array_values($request->validated('items'));
        $result = $commit->handle($request->user()->id, $items, asOf: $request->filled('as_of') ? $request->integer('as_of') : null);

        return response()->json([
            'message' => __('SMS kayıtları yazıldı.'),
            /** @var array{recorded: int, installments: int, reversed: int, corrected: int} */
            'data' => $result,
        ], 201);
    }

    /** Öğrenilmiş SMS kalıpları, en son kullanılan önce (en fazla 50). */
    public function patterns(): AnonymousResourceCollection
    {
        $patterns = SmsPattern::where('user_id', auth()->id())
            ->orderByDesc('last_used_at')->orderByDesc('id')
            ->get();

        return SmsPatternResource::collection($patterns);
    }

    /** Kalıbı siler; o bankanın sonraki SMS'i yeniden tahminle okunur. */
    public function destroyPattern(int $id): JsonResponse
    {
        SmsPattern::where('user_id', auth()->id())->whereKey($id)->firstOrFail()->delete();

        return response()->json(null, 204);
    }
}
