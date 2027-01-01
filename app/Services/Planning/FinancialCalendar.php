<?php

namespace App\Services\Planning;

use App\Models\Goal;
use App\Models\PersonalDebt;
use App\Models\RecurringRule;
use App\Models\SavingsCircle;
use App\Models\TermDeposit;
use App\Models\Transaction;
use App\Services\Cards\CardOverview;
use App\Support\BusinessDate;
use Carbon\CarbonImmutable;

/**
 * Bir ayın finans takvimi:
 * - Gerçekleşen: her gün için gelir ve gider toplamı (para birimine göre).
 * - Planlanan: tekrarlayan kuralların bugünden itibaren yazılacak tekrarları.
 *   Bugünden önce olup henüz yazılmamış tekrarlar bugüne düşer.
 * - Kredi kartı taksitleri ve ekstrelerin son ödeme günleri.
 * - Kredi taksitleri, günü belli elden borçlar ve alacaklar (ADR 0043).
 * - Gün takibinde verilecekler ve kullanıcının sırası (ADR 0094).
 * - Vadeli hesabın vadesi; dolmuş ama kapatılmamış olan bugünde durur (ADR 0096).
 * - Hedeflerin son tarihleri ve aboneliklerin iptal için son günleri (ADR 0057).
 * - Kira yenilemesi, iadenin ve garantinin son günü (ADR 0087).
 */
class FinancialCalendar
{
    public function __construct(
        private PlannedItems $planned,
        private CardOverview $cards,
        private Deadlines $deadlines,
    ) {}

    /**
     * @return array{month: string, days: list<array{date: string, currency: string, income_minor: int, expense_minor: int}>, events: list<array{date: string, kind: string, title: string, type: string|null, amount_minor: int|null, currency: string, ref_id: int, planned: bool, remaining_minor?: int}>}
     */
    public function month(int $userId, CarbonImmutable $month, ?CarbonImmutable $today = null): array
    {
        $today = ($today ?? BusinessDate::today())->startOfDay();
        $start = $month->startOfMonth();
        $end = $month->endOfMonth()->startOfDay();

        $days = Transaction::where('user_id', $userId)
            ->whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->selectRaw("date, currency, SUM(CASE WHEN type = 'income' THEN amount_minor ELSE 0 END) as income_minor, SUM(CASE WHEN type = 'expense' THEN amount_minor ELSE 0 END) as expense_minor")
            ->groupBy('date', 'currency')
            ->orderBy('date')
            ->toBase()
            ->get()
            ->map(fn (object $row) => [
                'date' => substr((string) $row->date, 0, 10),
                'currency' => (string) $row->currency,
                'income_minor' => (int) $row->income_minor,
                'expense_minor' => (int) $row->expense_minor,
            ])
            ->values()
            ->all();

        $events = [];

        if ($end->greaterThanOrEqualTo($today)) {
            foreach ($this->planned->until($userId, $end, $today) as $item) {
                // Vadesi geçmiş ama henüz yazılmamış tekrar bugün yazılacak.
                $date = $item['date']->lessThan($today) ? $today : $item['date'];
                if ($date->lessThan($start)) {
                    continue;
                }
                $events[] = [
                    'date' => $date->toDateString(),
                    'kind' => $item['source'],
                    'title' => $item['title'],
                    'type' => $item['type'],
                    'amount_minor' => $item['amount_minor'],
                    'currency' => $item['currency'],
                    'ref_id' => $item['ref_id'],
                    'planned' => true,
                ];
            }
        }

        // Beklenen alacak: günü geçmiş olan bugünde durur.
        foreach ($end->greaterThanOrEqualTo($today) ? PersonalDebt::unpaid($userId, $end, PersonalDebt::LENT) : [] as $debt) {
            $date = $debt['due_on']->lessThan($today) ? $today : $debt['due_on'];
            if ($date->greaterThanOrEqualTo($start)) {
                $events[] = [
                    'date' => $date->toDateString(),
                    'kind' => 'receivable',
                    'title' => $debt['person'],
                    'type' => 'income',
                    'amount_minor' => $debt['remaining'],
                    'currency' => $debt['currency'],
                    'ref_id' => $debt['id'],
                    'planned' => true,
                ];
            }
        }

        // Planlananlarda olmayanlar: kullanıcının sırası ve tutarı belli olmayan altın günü.
        foreach ($end->greaterThanOrEqualTo($today) ? SavingsCircle::upcoming($userId, $start->max($today), $end) : [] as $round) {
            if ($round['kind'] === 'circle_turn' || $round['amount_minor'] === null) {
                $events[] = [
                    'date' => $round['date']->toDateString(), 'kind' => $round['kind'], 'title' => $round['title'],
                    'type' => $round['amount_minor'] === null ? null : 'income',
                    'amount_minor' => $round['amount_minor'], 'currency' => $round['currency'], 'ref_id' => $round['ref_id'], 'planned' => true,
                ];
            }
        }

        foreach ($end->greaterThanOrEqualTo($today) ? TermDeposit::maturing($userId, $end) : [] as $deposit) {
            $date = $deposit->matures_on->max($today);
            if ($date->greaterThanOrEqualTo($start)) {
                $events[] = [
                    'date' => $date->toDateString(), 'kind' => 'deposit', 'title' => $deposit->bank, 'type' => 'income',
                    'amount_minor' => $deposit->total(), 'currency' => $deposit->currency, 'ref_id' => $deposit->id, 'planned' => true,
                ];
            }
        }

        foreach ($this->cards->dueDates($userId, $start, $end, $today) as $due) {
            $events[] = [
                'date' => $due['date'],
                'kind' => 'card_due',
                'title' => $due['name'],
                'type' => 'expense',
                'amount_minor' => $due['amount_minor'],
                'currency' => $due['currency'],
                'ref_id' => $due['account_id'],
                // Kesilmemiş ekstrenin tutarı tahmindir.
                'planned' => $due['estimated'],
                // amount_minor ekstrenin tamamıdır (API sözleşmesi); ödenen düşülmüş hâli budur.
                'remaining_minor' => $due['remaining_minor'],
            ];
        }

        $goals = Goal::where('user_id', $userId)
            ->active() // Arşivdeki hedefin son tarihi takvime düşmez (ADR 0032).
            ->whereBetween('end_date', [$start->toDateString(), $end->toDateString()])
            ->get();
        foreach ($goals as $goal) {
            $events[] = [
                'date' => $goal->end_date->format('Y-m-d'),
                'kind' => 'goal_deadline',
                'title' => $goal->title,
                'type' => null,
                'amount_minor' => $goal->remaining()->minor,
                'currency' => $goal->currency,
                'ref_id' => $goal->id,
                'planned' => false,
            ];
        }

        // Tür boştur: tutar bilgi içindir, ayın planlanan giderine girmez (ödeme ayrı olaydır).
        foreach (RecurringRule::query()->cancelBetween($userId, $start->max($today), $end)->get() as $rule) {
            $events[] = [
                'date' => (string) $rule->cancel_by?->toDateString(),
                'kind' => 'cancel_by',
                'title' => $rule->description ?: (string) $rule->category?->name,
                'type' => null,
                'amount_minor' => $rule->amount->minor,
                'currency' => $rule->currency,
                'ref_id' => $rule->id,
                'planned' => false,
            ];
        }

        foreach ($this->deadlines->between($userId, $start->max($today), $end) as $d) {
            $events[] = [
                'date' => $d['date']->toDateString(),
                'kind' => $d['kind'],
                'title' => $d['title'],
                'type' => null,
                'amount_minor' => null,
                'currency' => 'TRY',
                'ref_id' => $d['ref_id'],
                'planned' => false,
            ];
        }

        usort($events, fn ($a, $b) => [$a['date'], $a['kind']] <=> [$b['date'], $b['kind']]);

        return ['month' => $start->format('Y-m'), 'days' => $days, 'events' => $events];
    }
}
