<?php

namespace App\Console\Commands;

use App\Jobs\SendPaymentReminders as SendPaymentRemindersJob;
use App\Models\Account;
use App\Models\User;
use App\Services\Planning\PaymentReminders;
use App\Support\BusinessDate;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Yaklaşan ödemeleri hatırlatma işlerini kuyruğa ekler (ADR 0024).
 *
 * Yalnızca hatırlatılacak bir şeyi olabilecek kullanıcılar seçilir:
 * hatırlatmayı açmış, gerçek (demo olmayan, silinmeyi beklemeyen) ve kesim
 * günü tanımlı bir kartı ya da en uzun pencerede (7 gün) tekrarı gelen,
 * tekrarlayan gideri ya da iptal günü yaklaşan aboneliği, kredi taksiti, elden borcu ya da
 * alacağı, toplanma günü gelen altın ya da para günü, vadesi dolan vadeli hesabı, sıradaki ödemesi gelen bağlı maaşı olanlar. İzlenen kirası ya da ürünü, zekât yılı olan da seçilir; günü iş hesaplar (ADR 0087).
 */
class SendPaymentReminders extends Command
{
    protected $signature = 'finance:send-payment-reminders';

    protected $description = 'Yaklaşan kart ödemeleri, tekrarlayan giderler, kredi taksitleri, borçlar, gün takibi, vadeli hesaplar, net maaş değişikliği, kira yenilemesi, iade, garanti ve zekât günleri için hatırlatma işlerini kuyruğa ekler';

    public function handle(): int
    {
        $today = BusinessDate::today();
        $horizon = $today->addDays(max(PaymentReminders::DAY_CHOICES))->toDateString();

        $cards = fn (QueryBuilder $q) => $q->selectRaw('1')->from('accounts')
            ->whereColumn('accounts.user_id', 'users.id')
            ->whereNull('accounts.archived_at')
            ->where('accounts.type', Account::CREDIT_CARD)
            ->whereNotNull('accounts.statement_day');
        $rules = fn (QueryBuilder $q) => $q->selectRaw('1')->from('recurring_rules')
            ->whereColumn('recurring_rules.user_id', 'users.id')
            ->where('recurring_rules.type', 'expense')
            ->whereNull('recurring_rules.paused_at')
            ->whereNotNull('recurring_rules.next_run_on')
            ->where(fn (QueryBuilder $w) => $w->whereDate('recurring_rules.next_run_on', '<=', $horizon)
                ->orWhereBetween('recurring_rules.cancel_by', [$today->toDateString(), $horizon]));

        $loans = fn (QueryBuilder $q) => $q->selectRaw('1')->from('loans')
            ->whereColumn('loans.user_id', 'users.id')
            ->where('loans.next_due_on', '<=', $horizon);
        $people = fn (QueryBuilder $q) => $q->selectRaw('1')->from('personal_debts')
            ->whereColumn('personal_debts.user_id', 'users.id')
            ->whereBetween('personal_debts.due_on', [$today->toDateString(), $horizon]);

        $circles = fn (QueryBuilder $q) => $q->selectRaw('1')->from('savings_circles')->join('savings_circle_rounds', 'savings_circle_rounds.savings_circle_id', '=', 'savings_circles.id')
            ->whereColumn('savings_circles.user_id', 'users.id')->whereNull('savings_circle_rounds.done_on')
            ->whereBetween('savings_circle_rounds.due_on', [$today->toDateString(), $horizon]);

        $deposits = fn (QueryBuilder $q) => $q->selectRaw('1')->from('term_deposits')->whereColumn('term_deposits.user_id', 'users.id')
            ->whereNull('term_deposits.closed_on')->whereBetween('term_deposits.matures_on', [$today->toDateString(), $horizon]);

        $rents = fn (QueryBuilder $q) => $q->selectRaw('1')->from('rents')->whereColumn('rents.user_id', 'users.id');
        $products = fn (QueryBuilder $q) => $q->selectRaw('1')->from('warranties')
            ->whereColumn('warranties.user_id', 'users.id')->whereNull('warranties.closed_on');

        $cars = fn (QueryBuilder $q) => $q->selectRaw('1')->from('vehicles')
            ->whereColumn('vehicles.user_id', 'users.id')->whereNull('vehicles.closed_on');

        $stockDays = fn (QueryBuilder $q) => $q->selectRaw('1')->from('stock_days')->whereColumn('stock_days.user_id', 'users.id')
            ->whereBetween('stock_days.on_date', [$today->toDateString(), $horizon]);

        $salaries = fn (QueryBuilder $q) => $q->selectRaw('1')->from('salary_links')->join('recurring_rules', 'recurring_rules.id', '=', 'salary_links.recurring_rule_id')
            ->whereColumn('salary_links.user_id', 'users.id')->whereNull('recurring_rules.paused_at')->whereBetween('recurring_rules.next_run_on', [$today->toDateString(), $horizon]);

        $homes = fn (QueryBuilder $q) => $q->selectRaw('1')->from('rental_homes')->whereColumn('rental_homes.user_id', 'users.id');

        $zakat = fn (QueryBuilder $q) => $q->selectRaw('1')->from('zakat_settings')->whereColumn('zakat_settings.user_id', 'users.id')->whereNotNull('zakat_settings.started_on');

        $count = 0;
        User::query()
            ->where('is_demo', false)
            ->whereNull('deletion_scheduled_at')
            ->where('payment_reminder_days', '>', 0)
            ->where(fn (Builder $q) => $q->whereExists($cards)->orWhereExists($rules)->orWhereExists($loans)->orWhereExists($people)->orWhereExists($circles)->orWhereExists($deposits)->orWhereExists($rents)->orWhereExists($products)->orWhereExists($cars)->orWhereExists($homes)->orWhereExists($stockDays)->orWhereExists($salaries)->orWhereExists($zakat))
            // İş, kaynağı olmayan tarafın sorgusunu hiç çalıştırmaz.
            // Alt sorgu kayıt varsa 1, yoksa NULL döner.
            ->select('id')
            ->addSelect([
                'has_cards' => fn (QueryBuilder $q) => $cards($q)->limit(1),
                'has_rules' => fn (QueryBuilder $q) => $rules($q)->limit(1),
                'has_loans' => fn (QueryBuilder $q) => $loans($q)->limit(1),
                'has_people' => fn (QueryBuilder $q) => $people($q)->limit(1),
                'has_circles' => fn (QueryBuilder $q) => $circles($q)->limit(1),
                'has_deposits' => fn (QueryBuilder $q) => $deposits($q)->limit(1),
                'has_rents' => fn (QueryBuilder $q) => $rents($q)->limit(1),
                'has_products' => fn (QueryBuilder $q) => $products($q)->limit(1),
                'has_cars' => fn (QueryBuilder $q) => $cars($q)->limit(1),
                'has_homes' => fn (QueryBuilder $q) => $homes($q)->limit(1),
                'has_stock_days' => fn (QueryBuilder $q) => $stockDays($q)->limit(1),
                'has_salary' => fn (QueryBuilder $q) => $salaries($q)->limit(1),
                'has_zakat' => fn (QueryBuilder $q) => $zakat($q)->limit(1),
            ])
            // Model değil düz satır: has_* alanları User'a ait değildir.
            ->toBase()
            ->chunkById(500, function ($rows) use ($today, &$count) {
                foreach ($rows as $row) {
                    SendPaymentRemindersJob::dispatch((int) $row->id, $today->toDateString(), (bool) $row->has_cards, (bool) $row->has_rules, $row->has_loans || $row->has_people || $row->has_circles || $row->has_deposits, $row->has_rents || $row->has_products || $row->has_cars || $row->has_homes || $row->has_stock_days || $row->has_salary || $row->has_zakat);
                    $count++;
                }
            });

        $this->info("{$count} kullanıcının ödeme hatırlatması kuyruğa eklendi.");

        return self::SUCCESS;
    }
}
