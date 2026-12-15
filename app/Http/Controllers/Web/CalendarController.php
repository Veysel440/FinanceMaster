<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Http\Requests\Planning\CalendarRequest;
use App\Services\Planning\FinancialCalendar;
use App\Support\BusinessDate;
use App\View\CalendarGrid;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Finans takvimi: ay ızgarası, ay özeti ve seçilen günün ayrıntısı. Ay
 * (?ay=YYYY-MM) ve gün (?gun=YYYY-MM-DD) adreste; JavaScript gerekmez.
 * Geçersiz ya da pencere dışı ay bu aya, ay dışındaki gün seçimsizliğe düşer.
 */
class CalendarController extends Controller
{
    public function __invoke(Request $request, FinancialCalendar $calendar): View
    {
        $today = BusinessDate::today();
        $month = self::month($request->query('ay'), $today) ?? $today->startOfMonth();
        $data = $calendar->month((int) $request->user()->id, $month, $today);

        $day = $request->query('gun');
        $selected = is_string($day) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 && str_starts_with($day, $month->format('Y-m-'))
            && checkdate((int) substr($day, 5, 2), (int) substr($day, 8, 2), (int) substr($day, 0, 4))
            ? $day : null;
        if ($selected === null && $month->format('Y-m') === $today->format('Y-m')) {
            $selected = $today->toDateString();
        }

        return view('calendar.index', [
            'month' => $month,
            'today' => $today,
            'grid' => CalendarGrid::build($data, $today, (string) $request->user()->currency),
            'selected' => $selected,
            'mainCurrency' => (string) $request->user()->currency,
        ]);
    }

    /** API ile aynı pencere: bugünden en çok CalendarRequest::YEARS yıl önce ya da sonra. */
    private static function month(mixed $value, CarbonImmutable $today): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) !== 1) {
            return null;
        }
        $month = CarbonImmutable::createFromFormat('!Y-m', $value);
        $now = $today->startOfMonth();

        return $month->betweenIncluded($now->subYears(CalendarRequest::YEARS), $now->addYears(CalendarRequest::YEARS)) ? $month : null;
    }
}
