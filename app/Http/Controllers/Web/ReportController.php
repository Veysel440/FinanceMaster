<?php

namespace App\Http\Controllers\Web;

use App\Domain\Money\Currency;
use App\Http\Controllers\Controller;
use App\Services\Insights\PeriodReport;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Raporlar: dönem (hafta, ay, yıl ya da özel aralık) özeti, önceki eşit süreli
 * dönemle kıyas, kategori dağılımı, en çok artan/azalan kategori ve son 12
 * ayın gelir-gideri. Seçim adreste (?donem, ?bas, ?bit, ?birim); geçersiz
 * değer "bu ay"a ve kullanıcının ana birimine düşer.
 */
class ReportController extends Controller
{
    public const PERIODS = ['hafta' => 'week', 'ay' => 'month', 'yil' => 'year', 'ozel' => 'custom'];

    /** Özel aralık en çok bir yıl; daha uzunu yıllık görünümle bakılır. */
    public const MAX_CUSTOM_DAYS = 366;

    public function __invoke(Request $request): View
    {
        $today = BusinessDate::today();
        $slug = is_string($request->query('donem')) && isset(self::PERIODS[$request->query('donem')]) ? $request->query('donem') : 'ay';
        $from = self::date($request->query('bas'));
        $to = self::date($request->query('bit'));

        if ($slug === 'ozel' && ($from === null || $to === null || $to->lessThan($from) || $from->diffInDays($to) >= self::MAX_CUSTOM_DAYS || $to->greaterThan($today->addYear()))) {
            $slug = 'ay';
        }

        $asked = $request->query('birim');
        $currency = is_string($asked) && in_array($asked, Currency::codes(), true) ? $asked : (string) $request->user()->currency;
        $window = PeriodReport::window(self::PERIODS[$slug], $today, $from, $to);

        return view('reports.index', [
            'slug' => $slug,
            'currency' => $currency,
            'window' => $window,
            'report' => PeriodReport::build((int) $request->user()->id, $currency, $window),
        ]);
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }
        $date = CarbonImmutable::createFromFormat('!Y-m-d', $value);

        return $date !== null && $date->format('Y-m-d') === $value && $date->year >= 2000 ? $date : null;
    }
}
