<?php

namespace App\Http\Controllers\Api\Card;

use App\Http\Controllers\Controller;
use App\Http\Requests\Card\TrackCardPayoffRequest;
use App\Http\Resources\Card\TrackedPayoffResource;
use App\Models\SavedCardPayoff;
use App\Services\Cards\TrackedPayoff;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

class TrackedPayoffController extends Controller
{
    /** İzlenen borçtan çıkış planı ve bugünkü durumu; plan yoksa `data` null. */
    public function show(Request $request, TrackedPayoff $payoff): JsonResponse
    {
        $tracked = $payoff->for((int) $request->user()->id, BusinessDate::today());

        return response()->json(['data' => $tracked === null ? null : new TrackedPayoffResource($tracked)]);
    }

    /** Planı izlemeye alır; varsa öncekinin yerine geçer. Ödeme yapmaz, işlem yazmaz. */
    public function update(TrackCardPayoffRequest $request, TrackedPayoff $payoff): JsonResponse
    {
        $input = $request->plan();
        if (! $payoff->save((int) $request->user()->id, $input['monthly'], $input['rates'], (string) $request->validated('order'), BusinessDate::today())) {
            throw ValidationException::withMessages(['monthly' => __('cards.payoff.cannotTrack')]);
        }

        return $this->show($request, $payoff);
    }

    /** İzlemeyi bırakır; kartlara ve işlemlere dokunmaz. */
    public function destroy(Request $request): Response
    {
        SavedCardPayoff::where('user_id', $request->user()->id)->delete();

        return response()->noContent();
    }
}
