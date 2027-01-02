<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Brüt maaş kaydı (ADR 0100). `salary` yazıldığı aydan sonraki kayda kadar sürer, 0 ise o aydan sonra maaş yoktur;
 * `extra` yalnızca o aya eklenir (ikramiye, prim, fazla mesai).
 *
 * @property int $user_id
 * @property CarbonImmutable $month Ayın ilk günü.
 * @property string $kind
 * @property int $gross_minor
 * @property bool $new_job Yeni işveren vergiyi sıfırdan hesaplamaya başlar.
 */
class SalaryEntry extends Model
{
    public const SALARY = 'salary';

    public const EXTRA = 'extra';

    public const KINDS = [self::SALARY, self::EXTRA];

    protected $fillable = ['user_id', 'month', 'kind', 'gross_minor', 'new_job'];

    protected $casts = ['month' => 'immutable_date:Y-m-d', 'gross_minor' => 'integer', 'new_job' => 'boolean'];

    /**
     * Yılın ayları, Payroll::year biçiminde. Önceki yıldan süren maaş ocakta devam eder.
     *
     * @return array<int, array{gross: int, new_job: bool}>
     */
    public static function monthsOf(int $userId, int $year): array
    {
        $entries = self::where('user_id', $userId)->where('month', '<=', $year.'-12-01')->orderBy('month')->get();
        $salary = (int) $entries->where('kind', self::SALARY)->where(fn (self $e) => $e->month->year < $year)->last()?->gross_minor;
        $own = $entries->where(fn (self $e) => $e->month->year === $year)->groupBy(fn (self $e) => $e->month->month);
        $months = [];
        foreach (range(1, 12) as $month) {
            $start = $own->get($month)?->firstWhere('kind', self::SALARY);
            $salary = $start !== null ? $start->gross_minor : $salary;
            $gross = $salary + (int) $own->get($month)?->firstWhere('kind', self::EXTRA)?->gross_minor;
            if ($gross > 0) {
                $months[$month] = ['gross' => $gross, 'new_job' => $start !== null && $start->new_job];
            }
        }

        return $months;
    }
}
