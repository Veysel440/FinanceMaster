<?php

namespace App\Http\Controllers\Web;

use App\Actions\Installments\SaveInstallmentPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Web\StoreInstallmentForm;
use App\Http\Requests\Web\TryInstallmentForm;
use App\Models\InstallmentPlan;
use App\Services\Cards\CardOverview;
use App\Services\CategoryService;
use App\Services\Insights\CardUrgency;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Collator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Kredi kartları: ilk ödenmesi gereken kart önce, limit çubuğu, son ekstre ve
 * açık dönem, 12 aylık taksit yükü, kart başına taksitli alışverişler ve yanda
 * taksitli alışveriş formu. Hesaplar CardOverview'dan (API ile aynı).
 */
class CardController extends Controller
{
    public function __construct(private SaveInstallmentPlan $save) {}

    public function index(Request $request, CardOverview $overview, CategoryService $categories): View
    {
        $userId = (int) $request->user()->id;
        $today = BusinessDate::today();
        $result = $overview->forUser($userId, $today);
        $cards = CardUrgency::rank($result['cards']);

        $plans = InstallmentPlan::with('category:id,name')
            ->where('user_id', $userId)
            ->whereIn('account_id', array_column($cards, 'account_id'))
            ->orderByRaw("status <> 'active'")
            ->orderByRaw('next_charge_on IS NULL')
            ->orderBy('next_charge_on')
            ->orderByDesc('id')
            ->limit(500)
            ->get()
            ->groupBy('account_id');

        $collator = new Collator(app()->getLocale());

        return view('cards.index', [
            'cards' => $cards,
            'schedule' => $this->schedule($result['schedule'], $today),
            'plans' => $plans,
            'categories' => $categories->getUserCategories()
                ->sort(fn ($a, $b) => ((bool) $a->is_default <=> (bool) $b->is_default) ?: $collator->compare($a->name, $b->name))
                ->values(),
            'today' => $today,
            // "Almadan önce dene" sayfasından gelindiyse form dolu açılır; tutar adreste taşınmaz.
            'trial' => $request->boolean('deneme') ? TryInstallmentForm::stored($request) : null,
        ]);
    }

    public function store(StoreInstallmentForm $request): RedirectResponse
    {
        $this->save->create((int) $request->user()->id, $request->validated());
        TryInstallmentForm::forget($request);

        return redirect()->route('cards.index')->with('status', __('cards.form.created'));
    }

    public function close(int $plan): RedirectResponse
    {
        return $this->act(fn () => $this->save->close($this->find($plan)), 'cards.toast.close');
    }

    public function cancel(int $plan): RedirectResponse
    {
        return $this->act(fn () => $this->save->cancel($this->find($plan)), 'cards.toast.cancel');
    }

    public function destroy(int $plan): RedirectResponse
    {
        return $this->act(fn () => $this->save->delete($this->find($plan)), 'cards.toast.delete');
    }

    /** Plan artık etkin değil, kart arşivde… gibi durumlar form hatası olur. */
    private function act(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (ValidationException $e) {
            return redirect()->route('cards.index')->withErrors(['form' => collect($e->errors())->flatten()->first()]);
        }

        return redirect()->route('cards.index')->with('status', __($message));
    }

    /**
     * 12 ay × para birimi tablosu; boş aylar 0. Çubuk yüksekliği o birimin en
     * büyük ayına göre (birimler birbirine oranlanmaz).
     *
     * @param  list<array{month: string, currency: string, amount_minor: int}>  $rows
     * @return array<string, list<array{month: string, minor: int, height: int}>>
     */
    private function schedule(array $rows, CarbonImmutable $today): array
    {
        $by = [];
        foreach ($rows as $r) {
            $by[$r['currency']][$r['month']] = $r['amount_minor'];
        }
        $out = [];
        foreach ($by as $currency => $months) {
            $max = max($months);
            for ($i = 0, $m = $today->startOfMonth(); $i < CardOverview::SCHEDULE_MONTHS; $i++, $m = $m->addMonth()) {
                $minor = $months[$m->format('Y-m')] ?? 0;
                // Sıfır olmayan ay en az %4 görünür; tavan bölme küçük ayı kaybetmez.
                $height = $minor === 0 ? 0 : max(4, intdiv($minor * 100 + $max - 1, $max));
                $out[$currency][] = ['month' => $m->format('Y-m'), 'minor' => $minor, 'height' => $height];
            }
        }
        ksort($out);

        return $out;
    }

    /** Başkasının planı da "yok" görünür. */
    private function find(int $id): InstallmentPlan
    {
        return InstallmentPlan::whereKey($id)->where('user_id', auth()->id())->first() ?? abort(404);
    }
}
