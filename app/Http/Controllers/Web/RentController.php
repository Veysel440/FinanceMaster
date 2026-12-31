<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreRentForm;
use App\Http\Requests\Web\TryRentForm;
use App\Models\Rent;
use App\Services\Rents\Rents;
use App\Support\BusinessDate;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Kira artışı (ADR 0085): yenileme günü, yasal tavan ve istenen tutarın denenmesi. Düzenli ödemeyi değiştirmez. */
class RentController extends Controller
{
    public function index(Request $request, Rents $rents): View
    {
        $userId = (int) $request->user()->id;

        return view('rent.index', [
            'items' => $rents->of($userId, TryRentForm::stored($request), BusinessDate::today()),
            'candidates' => Rents::candidates($userId),
            'today' => BusinessDate::todayString(),
        ]);
    }

    public function store(StoreRentForm $request): RedirectResponse
    {
        // Kural tekildir: çift gönderim ikinci kaydı açmaz.
        Rent::createOrFirst(['recurring_rule_id' => (int) $request->validated('recurring_rule_id')], ['user_id' => $request->user()->id, 'started_on' => $request->validated('started_on')]);

        return redirect()->route('rent.index')->with('status', __('rent.added'));
    }

    public function try(TryRentForm $request, int $rent): RedirectResponse
    {
        $this->find($rent);
        $request->remember($rent);

        return redirect()->to(route('rent.index').'#kira-'.$rent);
    }

    public function destroy(int $rent): RedirectResponse
    {
        $this->find($rent)->delete();

        return redirect()->route('rent.index')->with('status', __('rent.removed'));
    }

    /** Başkasının kaydı da "yok" görünür. */
    private function find(int $id): Rent
    {
        return Rent::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
