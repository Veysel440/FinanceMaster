<?php

namespace App\Services\Salary;

use App\Domain\Salary\Payroll;
use App\Models\RecurringRule;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Services\Rents\Rents;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Bu yılın maaş sayfası (ADR 0100, 0101): web ve API aynı hesabı gösterir.
 *
 * @phpstan-import-type Row from Payroll
 *
 * @phpstan-type Linked array{link: SalaryLink, state: 'paused'|'unfit'|'unknown'|'stopped'|'current'|'next', next: CarbonImmutable|null, net: int|null}
 * @phpstan-type Report array{year: int, month: int, known: bool, rows: array<int, Row>, return: array{needed: bool, extra: int}|null, entries: Collection<int, SalaryEntry>, linked: Linked|null, candidates: Collection<int, RecurringRule>}
 */
final class SalaryReport
{
    /** @return Report */
    public static function for(int $userId): array
    {
        $today = BusinessDate::today();
        $rules = Payroll::rules($today->year);
        $entries = SalaryEntry::of($userId);
        $rows = $rules === null ? [] : Payroll::year($rules, SalaryEntry::monthsOf($entries, $today->year));
        $link = SalaryLink::with('rule.category:id,name')->where('user_id', $userId)->first();

        return [
            'year' => $today->year,
            'month' => $today->month,
            'known' => $rules !== null,
            'rows' => $rows,
            'return' => $rules === null ? null : Payroll::annualReturn($rules, $rows),
            'entries' => $entries->reverse()->values()->toBase(),
            'linked' => $link === null ? null : self::linked($link),
            'candidates' => $link !== null || $rows === [] ? collect() : Rents::eligible($userId)->where('type', 'income')->with('category:id,name')->orderByDesc('amount_minor')->orderBy('id')->get()->toBase(),
        ];
    }

    /** `net` yalnızca düzenli gelirdeki tutardan farklıysa (`next`) onaylanır. @return Linked */
    private static function linked(SalaryLink $link): array
    {
        $rule = $link->rule;
        $next = $rule->isPaused() ? null : $rule->next_run_on;
        $nets = $next === null ? null : SalaryNets::of($link->user_id);
        $net = $next === null ? null : $nets?->on($next);

        return ['link' => $link, 'next' => $next, 'net' => $net, 'state' => match (true) {
            $next === null => 'paused',
            ! SalaryNets::fits($rule) => 'unfit',
            $net === null => 'unknown',
            $net === 0 => 'stopped',
            $nets->changed($rule, $next) === null => 'current',
            default => 'next',
        }];
    }
}
