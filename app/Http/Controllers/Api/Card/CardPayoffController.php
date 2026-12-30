<?php

namespace App\Http\Controllers\Api\Card;

use App\Http\Controllers\Controller;
use App\Http\Requests\Card\CardPayoffRequest;
use App\Http\Resources\Card\CardPayoffResource;
use App\Services\Cards\CardPayoff;
use App\Support\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

class CardPayoffController extends Controller
{
    /**
     * "Borçtan çıkış planı" (ADR 0084): TL kart borcu ayda belli bir tutarla ne zaman biter, ne kadar
     * faiz ve vergi işler? Limiti girilmemiş kart hesaba girmez. Hiçbir şey kaydetmez.
     */
    public function __invoke(CardPayoffRequest $request, CardPayoff $payoff): JsonResponse
    {
        $today = BusinessDate::today();
        ['cards' => $cards, 'start' => $start] = $payoff->cards((int) $request->user()->id, $today);
        if ($cards === []) {
            throw ValidationException::withMessages(['monthly' => __('cards.payoff.noCards')]);
        }
        $input = $request->plan();

        return response()->json(['data' => new CardPayoffResource([
            ...$payoff->run($cards, $input['monthly'], $input['rates']),
            'monthly' => $input['monthly'], 'cards' => $cards, 'start' => $start,
            'restructured' => $payoff->restructured($cards, $today), 'per_card' => $payoff->restructuredPerCard($cards, $today),
        ])]);
    }
}
