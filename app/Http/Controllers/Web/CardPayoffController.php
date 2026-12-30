<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\TryCardPayoffForm;
use App\Models\SavedCardPayoff;
use App\Services\Cards\CardPayoff;
use App\Services\Cards\TrackedPayoff;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** "Borçtan çıkış planı" (ADR 0084): kart borcu ne zaman biter, ne kadar faiz işler? Yalnızca izlenen plan kaydedilir. */
class CardPayoffController extends Controller
{
    public function show(Request $request, CardPayoff $payoff, TrackedPayoff $trackedPayoff): View|RedirectResponse
    {
        $today = BusinessDate::today();
        $data = $payoff->cards((int) $request->user()->id, $today);
        $tracked = $trackedPayoff->for((int) $request->user()->id, $today);
        if ($tracked === null && $data['cards'] === [] && $data['without_limit'] === []) {
            return redirect()->route('cards.index');
        }
        $input = $data['cards'] === [] ? null : TryCardPayoffForm::stored($request);
        if ($input === null && $tracked !== null && $data['cards'] !== []) {
            $input = ['monthly' => $tracked['plan']->monthly_minor, 'rates' => $tracked['plan']->rates];
        }

        return view('cards.payoff', [
            ...$data,
            'tracked' => $tracked,
            'input' => $input,
            'result' => $input === null ? null : $payoff->run($data['cards'], $input['monthly'], $input['rates']),
            'restructured' => $input === null ? [] : $payoff->restructured($data['cards'], $today),
            'perCard' => $input === null ? [] : $payoff->restructuredPerCard($data['cards'], $today),
        ]);
    }

    public function store(TryCardPayoffForm $request): RedirectResponse
    {
        $request->remember();

        return redirect()->route('cards.payoff');
    }

    /** Ekrandaki denemeyi izlemeye alır; tutarlar oturumdaki son denemedendir. */
    public function track(Request $request, TrackedPayoff $payoff): RedirectResponse
    {
        ['order' => $order] = $request->validate(['order' => ['required', 'string', Rule::in([CardPayoff::HIGHEST_RATE, CardPayoff::SMALLEST])]]);
        $input = TryCardPayoffForm::stored($request);
        if ($input === null || ! $payoff->save((int) $request->user()->id, $input['monthly'], $input['rates'], $order, BusinessDate::today())) {
            return redirect()->route('cards.payoff')->withErrors(['form' => __('cards.payoff.cannotTrack')]);
        }

        return redirect()->route('cards.payoff')->with('status', __('cards.payoff.trackedToast'));
    }

    public function untrack(Request $request): RedirectResponse
    {
        SavedCardPayoff::where('user_id', $request->user()->id)->delete();

        return redirect()->route('cards.index')->with('status', __('cards.payoff.untrackedToast'));
    }
}
