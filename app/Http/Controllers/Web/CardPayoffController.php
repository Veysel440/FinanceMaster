<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\TryCardPayoffForm;
use App\Services\Cards\CardPayoff;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Borçtan çıkış planı" (ADR 0084): kart borcu ne zaman biter, ne kadar faiz işler? Veritabanına yazmaz. */
class CardPayoffController extends Controller
{
    public function show(Request $request, CardPayoff $payoff): View|RedirectResponse
    {
        $today = BusinessDate::today();
        $data = $payoff->cards((int) $request->user()->id, $today);
        if ($data['cards'] === [] && $data['without_limit'] === []) {
            return redirect()->route('cards.index');
        }
        $input = $data['cards'] === [] ? null : TryCardPayoffForm::stored($request);

        return view('cards.payoff', [
            ...$data,
            'input' => $input,
            'result' => $input === null ? null : $payoff->run($data['cards'], $input['monthly'], $input['rates']),
            'restructured' => $input === null ? [] : $payoff->restructured($data['cards'], $today),
            // Birden çok kart varsa her biri ayrı da yapılandırılabilir.
            'perCard' => $input === null || count($data['cards']) < 2 ? [] : array_map(fn (array $c) => ['name' => $c['name'], 'terms' => $payoff->restructured([$c], $today)], $data['cards']),
        ]);
    }

    public function store(TryCardPayoffForm $request): RedirectResponse
    {
        $request->remember();

        return redirect()->route('cards.payoff');
    }
}
