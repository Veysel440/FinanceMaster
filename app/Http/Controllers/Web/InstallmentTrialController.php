<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\TryInstallmentForm;
use App\Models\Account;
use App\Services\Cards\InstallmentTrial;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** "Almadan önce dene" (ADR 0042): taksitli alışverişin yükü. Veritabanına yazmaz. */
class InstallmentTrialController extends Controller
{
    public function show(Request $request, InstallmentTrial $trial): View|RedirectResponse
    {
        $today = BusinessDate::today();
        $cards = Account::where('user_id', $request->user()->id)->active()
            ->where('type', Account::CREDIT_CARD)->orderBy('id')->get();
        if ($cards->isEmpty()) {
            return redirect()->route('cards.index');
        }

        // Kart bu arada silinmiş ya da arşivlenmiş olabilir: deneme yalnızca kullanıcının etkin kartlarında sürer.
        $input = TryInstallmentForm::stored($request);
        $card = $input === null ? null : $cards->firstWhere('id', $input['account_id']);

        return view('cards.trial', [
            'cards' => $cards,
            'today' => $today,
            'input' => $card === null ? null : $input,
            'result' => $card === null ? null : $trial->run($card, $input['total'], $input['count'], CarbonImmutable::parse($input['date']), $input['cash'], $today),
        ]);
    }

    public function store(TryInstallmentForm $request): RedirectResponse
    {
        $request->remember();

        return redirect()->route('cards.trial');
    }
}
