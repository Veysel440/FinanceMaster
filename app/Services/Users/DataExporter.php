<?php

namespace App\Services\Users;

use App\Domain\Market\DecimalText;
use App\Domain\Money\Currency;
use App\Domain\Money\Money;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Budget;
use App\Models\BudgetPeriodStart;
use App\Models\BudgetRollover;
use App\Models\CardCycle;
use App\Models\Category;
use App\Models\EmergencyFundSetting;
use App\Models\FinancialHealthSnapshot;
use App\Models\FinancialInsight;
use App\Models\FuelFill;
use App\Models\Goal;
use App\Models\GoalAutosave;
use App\Models\GoalAutosaveRun;
use App\Models\GoalContribution;
use App\Models\ImportTemplate;
use App\Models\InstallmentPlan;
use App\Models\Loan;
use App\Models\LoanPayment;
use App\Models\NetWorthItem;
use App\Models\NetWorthValue;
use App\Models\PersonalDebt;
use App\Models\PersonalDebtPayment;
use App\Models\PortfolioTrade;
use App\Models\Project;
use App\Models\PushDevice;
use App\Models\Reconciliation;
use App\Models\RecurringPending;
use App\Models\RecurringRule;
use App\Models\Rent;
use App\Models\RentalHome;
use App\Models\RentalHomeExpense;
use App\Models\RentalHomeTotal;
use App\Models\RentTaxAnswer;
use App\Models\SalaryEntry;
use App\Models\SalaryLink;
use App\Models\SavedCardPayoff;
use App\Models\SavingsCircle;
use App\Models\SavingsCircleRound;
use App\Models\Scenario;
use App\Models\ScenarioChange;
use App\Models\SmsPattern;
use App\Models\SmsReceipt;
use App\Models\SpendingPlanSetting;
use App\Models\StockDay;
use App\Models\StockWatch;
use App\Models\SubscriptionDetail;
use App\Models\TermDeposit;
use App\Models\TransactionRule;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warranty;
use App\Models\ZakatPayment;
use App\Models\ZakatSetting;
use App\Models\ZakatYear;
use App\Services\AccountService;
use App\View\AssetText;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Kullanıcının bütün verisini tek bir JSON belgesi olarak yazar (KVKK md. 11,
 * GDPR md. 15 ve 20: erişim ve taşınabilirlik).
 *
 * - Veri belleğe toplanmaz: her bölüm 500'lük parçalar hâlinde okunup akışa
 *   yazılır. Bellek kullanımı kayıt sayısından bağımsızdır.
 * - Bütün okumalar tek veritabanı işleminde yapılır. Bağlantı READ COMMITTED
 *   çalışır (config/database.php); yalnızca bu işlem REPEATABLE READ açılır.
 *   Böylece dosya tutarlı bir anlık görüntüdür: dışa aktarma sürerken eklenen
 *   bir işlem ya da yarım görünen bir transfer dosyaya girmez.
 * - Tutarlar ondalık metin, para birimi her satırda ayrıdır. Kimlikler dosya
 *   içinde birbirine bağlantıdır; okunabilirlik için ad da yazılır.
 * - Gizli alanlar (parola özeti, oturum içeriği, API belirtecinin kendisi,
 *   iki adımlı doğrulama anahtarı ve kurtarma kodları, e-posta onay
 *   belirteci) ve iç teknik tablolar (tekrar anahtarları, bir hatırlatmanın
 *   iki kez gönderilmesini önleyen kayıtlar) dışarıda kalır; gönderilen
 *   bildirimlerin kendisi `notifications` bölümündedir. Oturumların ve belirteçlerin yalnızca bilgisi (cihaz,
 *   IP, son kullanım) yazılır; profil fotoğrafı dosyanın içinde data URI
 *   olarak gelir.
 */
class DataExporter
{
    public const FORMAT = 'financemaster-export';

    /**
     * 2: otomatik birikim planları ve çalışmaları, bildirim tercihleri, hedefin
     * arşiv tarihi, kredi planının ayrıntısı eklendi.
     * 3: anlık bildirim alan telefonlar eklendi. Eski alanlar aynıdır.
     * 4: izlenen borçtan çıkış planı eklendi. Eski alanlar aynıdır.
     * 5: kira sözleşmeleri eklendi. Eski alanlar aynıdır.
     * 6: garanti ve iade takibi eklendi. Eski alanlar aynıdır.
     * 7: kira sözleşmesine onaylanan son artış eklendi. Eski alanlar aynıdır.
     * 8: araçlar ve son günleri eklendi. Eski alanlar aynıdır.
     * 9: aracın yakıt kayıtları eklendi. Eski alanlar aynıdır.
     * 10: kira beyanı hazırlığı (evler, yıllık toplamlar, istisna soruları) eklendi. Eski alanlar aynıdır.
     * 12: gün takibi (günler ve dönemleri) eklendi. Eski alanlar aynıdır.
     * 14: vadeli hesaplar eklendi. Eski alanlar aynıdır.
     * 15: vadeli hesabın transferleri ve getiri işleminin bağı eklendi. Eski alanlar aynıdır.
     * 16: takip edilen hisseler eklendi. Eski alanlar aynıdır.
     * 17: borsa günleri eklendi. Eski alanlar aynıdır.
     * 18: brüt maaş kayıtları eklendi. Eski alanlar aynıdır.
     * 19: maaşın bağlı olduğu düzenli gelir eklendi. Eski alanlar aynıdır.
     * 20: zekât yılı, kesinleşen yıllar ve verilenler eklendi. Eski alanlar aynıdır.
     */
    public const VERSION = 21;

    private const CHUNK = 500;

    private const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /** @var array<int, string> */
    private array $accountNames = [];

    /** @var array<int, string> */
    private array $categoryNames = [];

    public function __construct(private AccountService $accounts) {}

    /**
     * @param  resource  $out  Yazılabilir akış (php://output, dosya, bellek).
     * @return array<string, int> Bölüm başına kayıt sayısı.
     */
    public function write(User $user, $out): array
    {
        // Yalnızca sıradaki işlemi etkiler; açık bir işlemin içinden değiştirilemez.
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ');
        }

        return DB::transaction(function () use ($user, $out) {
            $user = $user->fresh() ?? $user; // Profil de aynı anlık görüntüden okunur.
            $this->accountNames = Account::where('user_id', $user->id)->pluck('name', 'id')->all();
            // Ortak (varsayılan) kategoriler de işlemlerde kullanılır; adları için yüklenir.
            $this->categoryNames = Category::where('user_id', $user->id)->orWhereNull('user_id')->pluck('name', 'id')->all();

            fwrite($out, "{\n");
            fwrite($out, '  "format": '.$this->json(self::FORMAT).",\n");
            fwrite($out, '  "version": '.self::VERSION.",\n");
            fwrite($out, '  "exported_at": '.$this->json(now()->toIso8601String()).",\n");
            fwrite($out, '  "notes": '.$this->json([
                'amounts' => 'Tutarlar ondalık metindir (ör. "1250.50"); para birimi her kayıtta ayrıdır.',
                'ids' => 'Kimlikler bu dosya içindeki kayıtları birbirine bağlar.',
                'balances' => 'Hesap bakiyesi saklanmaz; açılış bakiyesi ve hareketlerden hesaplanmıştır.',
            ]).",\n");
            fwrite($out, '  "profile": '.$this->json($this->profile($user)));

            $counts = [];
            foreach ($this->sections($user) as $key => $rows) {
                $counts[$key] = $this->section($out, $key, $rows);
            }

            fwrite($out, "\n}\n");

            return $counts;
        });
    }

    private function decimal(int $minor, string $currency): string
    {
        return Money::ofMinor($minor, Currency::from($currency))->toDecimal();
    }

    /** @return array<string, iterable<array<string, mixed>>> */
    private function sections(User $user): array
    {
        $id = $user->id;

        return [
            'accounts' => $this->accountRows($id),
            'categories' => $this->map(
                Category::where('user_id', $id),
                fn (Category $c) => ['id' => $c->id, 'name' => $c->name, 'created_at' => $this->time($c->created_at)],
            ),
            'transactions' => $this->transactionRows($id),
            'transfers' => $this->map(Transfer::where('user_id', $id), fn (Transfer $t) => [
                'id' => $t->id,
                'date' => $this->date($t->date),
                ...$this->money('amount', $t->amount),
                'to_amount' => $t->to_amount->toDecimal(),
                'to_currency' => $t->to_amount->currency->value,
                'from_account_id' => $t->from_account_id,
                'from_account' => $this->accountNames[$t->from_account_id] ?? null,
                'to_account_id' => $t->to_account_id,
                'to_account' => $this->accountNames[$t->to_account_id] ?? null,
                'description' => $t->description,
                'created_at' => $this->time($t->created_at),
            ]),
            'recurring_rules' => $this->map(RecurringRule::where('user_id', $id), fn (RecurringRule $r) => [
                'id' => $r->id,
                'type' => $r->type,
                ...$this->money('amount', $r->amount),
                'amount_varies' => (bool) $r->amount_varies,
                'description' => $r->description,
                'frequency' => $r->frequency,
                'interval' => $r->interval,
                'start_date' => $this->date($r->start_date),
                'end_date' => $this->date($r->end_date),
                'cancel_by' => $this->date($r->cancel_by),
                'next_run_on' => $this->date($r->next_run_on),
                'paused_at' => $this->time($r->paused_at),
                'occurrence_count' => $r->occurrence_count,
                'account_id' => $r->account_id,
                'account' => $this->accountNames[$r->account_id] ?? null,
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
                'project_id' => $r->project_id,
            ]),
            'recurring_pendings' => $this->map(RecurringPending::where('user_id', $id), fn (RecurringPending $p) => [
                'recurring_rule_id' => $p->recurring_rule_id,
                'due_on' => $this->date($p->due_on),
                'created_at' => $this->time($p->created_at),
            ]),
            'installment_plans' => $this->map(InstallmentPlan::where('user_id', $id), fn (InstallmentPlan $p) => [
                'id' => $p->id,
                'description' => $p->description,
                ...$this->money('total', $p->total),
                'installment_count' => $p->installment_count,
                'purchase_date' => $this->date($p->purchase_date),
                'posted_count' => $p->posted_count,
                'next_charge_on' => $this->date($p->next_charge_on),
                'status' => $p->status,
                'account_id' => $p->account_id,
                'account' => $this->accountNames[$p->account_id] ?? null,
                'category_id' => $p->category_id,
                'category' => $this->categoryNames[$p->category_id] ?? null,
                'created_at' => $this->time($p->created_at),
            ]),
            'loans' => $this->map(Loan::with('payments')->where('user_id', $id), fn (Loan $l) => [
                'id' => $l->id,
                'name' => $l->name,
                'currency' => $l->currency,
                'amount' => $this->decimal($l->principal_minor, $l->currency),
                'installment' => $this->decimal($l->installment_minor, $l->currency),
                'installment_count' => $l->totalCount(),
                'opened_on' => $this->date($l->opened_on),
                'first_due_on' => $this->date($l->first_due_on),
                'next_due_on' => $this->date($l->next_due_on),
                'closed_on' => $this->date($l->closed_on),
                'remaining' => $this->decimal($l->remaining(), $l->currency),
                // Güncel ödeme planı: eklenen ödeme ya da yeniden yapılandırmadan sonra değişir.
                'plan' => [
                    'principal' => $this->decimal($l->plan_principal_minor, $l->currency),
                    'installment_count' => $l->installment_count,
                    'last_installment' => $this->decimal($l->last_installment_minor, $l->currency),
                    'paid_count' => $l->paid_count,
                    'paid_earlier' => $l->paid_earlier,
                    'counted_from' => $this->date($l->counted_from),
                ],
                'account_id' => $l->account_id,
                'account' => $this->accountNames[$l->account_id] ?? null,
                'category_id' => $l->category_id,
                'category' => $this->categoryNames[$l->category_id] ?? null,
                'transfer_id' => $l->transfer_id,
                'payments' => $l->payments->map(fn (LoanPayment $p) => [
                    'number' => $p->number,
                    'date' => $this->date($p->paid_on),
                    'principal' => $this->decimal($p->principal_minor, $l->currency),
                    'interest' => $this->decimal($p->interest_minor, $l->currency),
                    'transfer_id' => $p->transfer_id,
                    'transaction_id' => $p->transaction_id,
                ])->all(),
                'created_at' => $this->time($l->created_at),
            ]),
            'personal_debts' => $this->map(PersonalDebt::with('payments')->where('user_id', $id), fn (PersonalDebt $d) => [
                'id' => $d->id,
                'person' => $d->person,
                'direction' => $d->direction,
                'currency' => $d->currency,
                'amount' => $this->decimal($d->amount_minor, $d->currency),
                'remaining' => $this->decimal($d->remaining(), $d->currency),
                'date' => $this->date($d->opened_on),
                'due_on' => $this->date($d->due_on),
                'note' => $d->note,
                'transfer_id' => $d->transfer_id,
                'payments' => $d->payments->map(fn (PersonalDebtPayment $p) => [
                    'date' => $this->date($p->paid_on),
                    'amount' => $this->decimal($p->amount_minor, $d->currency),
                    'transfer_id' => $p->transfer_id,
                ])->all(),
                'created_at' => $this->time($d->created_at),
            ]),
            'transaction_rules' => $this->map(TransactionRule::where('user_id', $id), fn (TransactionRule $r) => [
                'id' => $r->id,
                'name' => $r->name,
                'priority' => $r->priority,
                'is_active' => $r->is_active,
                'match_type' => $r->match_type,
                'pattern' => $r->pattern,
                'type' => $r->type,
                'account_id' => $r->account_id,
                'account' => $r->account_id === null ? null : ($this->accountNames[$r->account_id] ?? null),
                'amount_min_minor' => $r->amount_min_minor,
                'amount_max_minor' => $r->amount_max_minor,
                'currency' => $r->currency,
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
                'project_id' => $r->project_id,
                'rename_to' => $r->rename_to,
                'last_applied_at' => $this->time($r->last_applied_at),
                'created_at' => $this->time($r->created_at),
            ]),
            'import_templates' => $this->map(ImportTemplate::where('user_id', $id), fn (ImportTemplate $t) => [
                'id' => $t->id,
                'name' => $t->name,
                'headers' => $t->headers,
                'mapping' => $t->mapping,
                'invert' => $t->invert,
                'learned_on_card' => $t->learned_on_card,
                'uses' => $t->uses,
                'last_used_at' => $this->time($t->last_used_at),
                'created_at' => $this->time($t->created_at),
            ]),
            // SMS kalıpları ve izleri (ADR 0021): SMS metni saklanmadığı için burada da yoktur.
            'sms_patterns' => $this->map(SmsPattern::where('user_id', $id), fn (SmsPattern $p) => [
                'id' => $p->id,
                'class' => $p->class,
                'uses' => $p->uses,
                'last_used_at' => $this->time($p->last_used_at),
                'created_at' => $this->time($p->created_at),
            ]),
            'sms_receipts' => $this->map(SmsReceipt::where('user_id', $id), fn (SmsReceipt $r) => [
                'id' => $r->id,
                'transaction_id' => $r->transaction_id,
                'installment_plan_id' => $r->installment_plan_id,
                'created_at' => $this->time($r->created_at),
            ]),
            // Telefonun bildirim adresi yazılmaz: bilen herkes o telefona ileti gönderebilir.
            'push_devices' => $this->map(PushDevice::where('user_id', $id), fn (PushDevice $d) => [
                'platform' => $d->platform,
                'created_at' => $this->time($d->created_at),
            ]),
            'budgets' => $this->map(Budget::where('user_id', $id), fn (Budget $b) => [
                'id' => $b->id,
                'month' => $b->month->format('Y-m'),
                ...$this->money('amount', $b->amount),
                'category_id' => $b->category_id,
                'category' => $this->categoryNames[$b->category_id] ?? null,
            ]),
            'budget_rollovers' => $this->map(BudgetRollover::where('user_id', $id), fn (BudgetRollover $r) => [
                'category_id' => $r->category_id,
                'category' => $this->categoryNames[$r->category_id] ?? null,
                'mode' => $r->mode->value,
                'cap' => $r->cap_minor === null ? null : Money::ofMinor($r->cap_minor, Currency::from($r->currency))->toDecimal(),
                'currency' => $r->currency,
                'starts' => $r->starts_month->format('Y-m'),
            ]),
            'budget_period_starts' => $this->map(BudgetPeriodStart::where('user_id', $id), fn (BudgetPeriodStart $s) => [
                'month' => $s->month->format('Y-m'),
                'starts_on' => $this->date($s->starts_on),
            ]),
            'goals' => $this->map(Goal::where('user_id', $id), fn (Goal $g) => [
                'id' => $g->id,
                'title' => $g->title,
                ...$this->money('target_amount', $g->target_amount),
                'current_amount' => $g->current_amount->toDecimal(),
                'end_date' => $this->date($g->end_date),
                'archived_at' => $this->time($g->archived_at),
                'created_at' => $this->time($g->created_at),
            ]),
            'goal_autosaves' => $this->map(GoalAutosave::with('goal:id,currency')->where('user_id', $id), fn (GoalAutosave $a) => [
                'id' => $a->id,
                'goal_id' => $a->goal_id,
                'mode' => $a->mode,
                'amount' => $a->amount_minor === null ? null : $this->decimal($a->amount_minor, $a->goal->currency),
                'percent' => $a->percent_bp === null ? null : bcdiv((string) $a->percent_bp, '100', 2),
                'currency' => $a->goal->currency,
                'day' => $a->day,
                'moves_money' => $a->moves_money,
                'from_account_id' => $a->from_account_id,
                'from_account' => $this->accountNames[$a->from_account_id] ?? null,
                'to_account_id' => $a->to_account_id,
                'to_account' => $this->accountNames[$a->to_account_id] ?? null,
                'next_run_on' => $this->date($a->next_run_on),
                'last_status' => $a->last_status,
                'paused_at' => $this->time($a->paused_at),
                'created_at' => $this->time($a->created_at),
            ]),
            'goal_autosave_runs' => $this->map(GoalAutosaveRun::with('goal:id,currency')->whereHas('goal', fn ($q) => $q->where('user_id', $id)), fn (GoalAutosaveRun $r) => [
                'id' => $r->id,
                'goal_id' => $r->goal_id,
                'goal_autosave_id' => $r->goal_autosave_id,
                'month' => $r->period,
                'date' => $this->date($r->ran_on),
                'status' => $r->status,
                'amount' => $this->decimal($r->amount_minor, $r->goal->currency),
                'currency' => $r->goal->currency,
                'goal_contribution_id' => $r->goal_contribution_id,
                'transfer_id' => $r->transfer_id,
                'reversed_at' => $this->time($r->reversed_at),
            ]),
            'goal_contributions' => $this->map(GoalContribution::where('user_id', $id), fn (GoalContribution $c) => [
                'id' => $c->id,
                'goal_id' => $c->goal_id,
                'date' => $this->date($c->date),
                ...$this->money('amount', $c->amount),
                'note' => $c->note,
                'is_opening' => $c->is_opening,
            ]),
            'scenarios' => $this->map(Scenario::with('adjustments')->where('user_id', $id), fn (Scenario $s) => [
                'id' => $s->id,
                'name' => $s->name,
                'currency' => $s->currency,
                'changes' => $s->adjustments->map(fn (ScenarioChange $c) => [
                    'kind' => $c->kind->value,
                    'label' => $c->label,
                    'amount' => $c->amount_minor === null ? null : Money::ofMinor($c->amount_minor, Currency::from($s->currency))->toDecimal(),
                    'percent' => $c->percent,
                    'recurring_rule_id' => $c->recurring_rule_id,
                    'starts_on' => $this->date($c->starts_on),
                    'months' => $c->months,
                ])->all(),
                'created_at' => $this->time($s->created_at),
            ]),
            'net_worth_items' => $this->map(NetWorthItem::with('values')->where('user_id', $id), fn (NetWorthItem $i) => [
                'id' => $i->id,
                'name' => $i->name,
                'kind' => $i->kind->value,
                'currency' => $i->currency,
                'closed_on' => $this->date($i->closed_on),
                'values' => $i->values->map(fn (NetWorthValue $v) => [
                    'date' => $this->date($v->valued_on),
                    'amount' => Money::ofMinor($v->amount_minor, Currency::from($i->currency))->toDecimal(),
                ])->all(),
                'created_at' => $this->time($i->created_at),
            ]),
            'portfolio_trades' => $this->map(PortfolioTrade::where('user_id', $id), fn (PortfolioTrade $t) => [
                'id' => $t->id,
                'date' => $this->date($t->traded_on),
                'asset' => $t->symbol->value,
                'side' => $t->side,
                'quantity' => AssetText::decimal($t->quantity, 'en', grouped: false),
                'unit_price' => AssetText::decimal($t->price, 'en', grouped: false),
                'fee' => Money::ofMinor($t->fee_minor, Currency::TRY)->toDecimal(),
                'currency' => Currency::TRY->value,
                'note' => $t->note,
                'transfer_id' => $t->transfer_id,
                'created_at' => $this->time($t->created_at),
            ]),
            'reconciliations' => $this->map(Reconciliation::with('account:id,currency', 'pending')->where('user_id', $id), fn (Reconciliation $r) => [
                'id' => $r->id,
                'account_id' => $r->account_id,
                'account' => $this->accountNames[$r->account_id] ?? null,
                'date' => $this->date($r->statement_on),
                'bank_balance' => Money::ofMinor($r->bank_balance_minor, Currency::from($r->account->currency))->toDecimal(),
                'adjustment' => Money::ofMinor($r->adjustment_minor, Currency::from($r->account->currency))->toDecimal(),
                'currency' => $r->account->currency,
                'pending' => $r->pending->map(fn ($p) => ['transaction_id' => $p->transaction_id, 'transfer_id' => $p->transfer_id])->all(),
                'completed_at' => $this->time($r->completed_at),
            ]),
            // İzlenen borçtan çıkış planı (ADR 0084).
            'card_payoff_plans' => $this->map(SavedCardPayoff::where('user_id', $id), fn (SavedCardPayoff $p) => [
                'currency' => 'TRY',
                'monthly' => Money::ofMinor($p->monthly_minor, Currency::TRY)->toDecimal(),
                'order' => $p->sort,
                // Kart → aylık oran, yüzde.
                'rates' => (object) array_map(fn (int $basisPoints) => DecimalText::fromScaled($basisPoints, 2), $p->rates),
                'account_ids' => $p->card_ids,
                'start_month' => $p->start_month->format('Y-m'),
                'balances' => array_map(fn (int $minor) => Money::ofMinor($minor, Currency::TRY)->toDecimal(), $p->balances),
            ]),
            // Harcama planı tercihleri ve plana giren hesaplar (ADR 0059).
            'spending_plan_settings' => $this->map(SpendingPlanSetting::where('user_id', $id), fn (SpendingPlanSetting $s) => [
                'currency' => $s->currency,
                'source' => $s->source,
                'payday' => $s->payday?->toDateString(),
                'recurring_rule_id' => $s->recurring_rule_id,
                'period_days' => $s->period_days,
                'reserve' => $s->reserve_minor === null ? null : Money::ofMinor($s->reserve_minor, Currency::from($s->currency))->toDecimal(),
                'savings' => $s->savings_minor === null ? null : Money::ofMinor($s->savings_minor, Currency::from($s->currency))->toDecimal(),
            ]),
            // Kira sözleşmeleri (ADR 0085); tutar kuraldadır.
            'rents' => $this->map(Rent::where('user_id', $id), fn (Rent $r) => [
                'recurring_rule_id' => $r->recurring_rule_id,
                'started_on' => $r->started_on->toDateString(),
                'raised_for' => $r->raised_for?->toDateString(),
                'raised_from' => $r->raised_from_minor === null ? null : Money::ofMinor($r->raised_from_minor, Currency::TRY)->toDecimal(),
            ]),
            // Kira beyanı hazırlığı (ADR 0091); toplam evin tamamınındır, vergi saklanmaz.
            'rental_homes' => $this->map(RentalHome::with(['totals', 'expenses'])->where('user_id', $id), fn (RentalHome $h) => [
                'name' => $h->name,
                'recurring_rule_id' => $h->recurring_rule_id,
                'category_id' => $h->category_id,
                'share' => $h->share_part.'/'.$h->share_whole,
                'totals' => $h->totals->map(fn (RentalHomeTotal $t) => ['year' => $t->year, 'amount' => $this->decimal($t->amount_minor, 'TRY')])->all(),
                'expenses' => $h->expenses->map(fn (RentalHomeExpense $e) => [
                    'transaction_id' => $e->transaction_id, 'kind' => $e->kind, 'date' => $e->spent_on->toDateString(),
                    'amount' => $this->decimal($e->amount_minor, 'TRY'), 'note' => $e->note,
                ])->all(),
            ]),
            'rent_tax_answers' => $this->map(RentTaxAnswer::where('user_id', $id), fn (RentTaxAnswer $a) => $a->only(['year', ...RentTaxAnswer::QUESTIONS])),
            // Araçlar ve son günleri (ADR 0089).
            'vehicles' => $this->map(Vehicle::where('user_id', $id), fn (Vehicle $v) => [
                'project_id' => $v->project_id,
                'name' => $v->name,
                'mtv' => $v->mtv,
                'mtv_amount' => $v->mtv_minor === null ? null : $this->decimal($v->mtv_minor, 'TRY'),
                'mtv_paid_due' => $v->mtv_paid_due?->toDateString(),
                'inspection_on' => $v->inspection_on?->toDateString(),
                'exhaust_on' => $v->exhaust_on?->toDateString(),
                'insurance_on' => $v->insurance_on?->toDateString(),
                'casco_on' => $v->casco_on?->toDateString(),
                'closed_on' => $v->closed_on?->toDateString(),
                'fuel' => FuelFill::where('vehicle_id', $v->id)->orderBy('odometer_km')->get()->map(fn (FuelFill $f) => [
                    'transaction_id' => $f->transaction_id,
                    'odometer_km' => $f->odometer_km,
                    'litres' => $f->litres(),
                    'full' => $f->is_full,
                ])->all(),
            ]),
            // Günler ve dönemleri (ADR 0093, 0094); miktar para, gram ya da adettir.
            'savings_circles' => $this->map(SavingsCircle::with('rounds')->where('user_id', $id), fn (SavingsCircle $c) => [
                'name' => $c->name,
                'asset' => $c->asset,
                'quantity' => DecimalText::fromScaled($c->quantity, 4),
                'shares' => $c->shares,
                'frequency' => $c->frequency,
                'starts_on' => $c->starts_on->toDateString(),
                'rounds' => $c->rounds->map(fn (SavingsCircleRound $r) => [
                    'number' => $r->number, 'due_on' => $r->due_on->toDateString(), 'mine' => $r->mine, 'person' => $r->person,
                    'done_on' => $r->done_on?->toDateString(),
                    'quantity' => $r->quantity === null ? null : DecimalText::fromScaled($r->quantity, 4),
                    'transfer_id' => $r->transfer_id, 'portfolio_trade_id' => $r->portfolio_trade_id,
                ])->all(),
            ]),
            // Zekât (ADR 0102); tutarlar TL'dir. choices: varsayılandan farklı katılan ya da katılmayan kalemler.
            'zakat_settings' => $this->map(ZakatSetting::where('user_id', $id), fn (ZakatSetting $s) => [
                'started_on' => $s->started_on?->toDateString(),
                'choices' => $s->choices,
            ]),
            'zakat_years' => $this->map(ZakatYear::where('user_id', $id), fn (ZakatYear $y) => [
                'due_on' => $y->due_on->toDateString(),
                'recorded_on' => $y->recorded_on->toDateString(),
                'nisab' => DecimalText::fromScaled($y->nisab_minor, 2),
                'assets' => DecimalText::fromScaled($y->assets_minor, 2),
                'debts' => DecimalText::fromScaled($y->debts_minor, 2),
                'amount' => DecimalText::fromScaled($y->amount_minor, 2),
            ]),
            'zakat_payments' => $this->map(ZakatPayment::where('user_id', $id), fn (ZakatPayment $p) => [
                'id' => $p->id,
                'kind' => $p->kind,
                'paid_on' => $p->paid_on->toDateString(),
                'amount' => DecimalText::fromScaled($p->amount_minor, 2),
                'note' => $p->note,
            ]),
            // Vadeli hesaplar (ADR 0095, 0096); oranlar yüzdedir, tax_rate boşsa yasal oran kullanılır.
            'term_deposits' => $this->map(TermDeposit::where('user_id', $id), fn (TermDeposit $d) => [
                'bank' => $d->bank,
                'currency' => $d->currency,
                'principal' => DecimalText::fromScaled($d->principal_minor, 2),
                'rate' => DecimalText::fromScaled($d->rate, 2),
                'tax_rate' => $d->tax_rate === null ? null : DecimalText::fromScaled($d->tax_rate, 2),
                'opened_on' => $d->opened_on->toDateString(),
                'matures_on' => $d->matures_on->toDateString(),
                'closed_on' => $d->closed_on?->toDateString(),
                'received' => $d->received_minor === null ? null : DecimalText::fromScaled($d->received_minor, 2),
                'open_transfer_id' => $d->open_transfer_id,
                'close_transfer_id' => $d->close_transfer_id,
            ]),
            // Garantisi izlenen ürünler (ADR 0086).
            'warranties' => $this->map(Warranty::where('user_id', $id), fn (Warranty $w) => [
                'transaction_id' => $w->transaction_id,
                'name' => $w->name,
                'seller' => $w->seller,
                'online' => $w->online,
                'delivered_on' => $w->delivered_on->toDateString(),
                'return_days' => $w->return_days,
                'warranty_months' => $w->warranty_months,
                'repair_days' => $w->repair_days,
                'closed_on' => $w->closed_on?->toDateString(),
            ]),
            // Takip edilen hisseler (ADR 0097).
            'stock_watches' => $this->map(StockWatch::with('stock')->where('user_id', $id), fn (StockWatch $w) => [
                'code' => $w->stock->code,
                'note' => $w->note,
            ]),
            // Kullanıcının yazdığı borsa günleri (ADR 0098).
            // Brüt maaş kayıtları (ADR 0100); net saklanmaz, hesaplanır.
            'salary_entries' => $this->map(SalaryEntry::where('user_id', $id), fn (SalaryEntry $e) => [
                'month' => $e->month->format('Y-m'),
                'kind' => $e->kind,
                'gross' => DecimalText::fromScaled($e->gross_minor, 2),
                'new_job' => $e->new_job,
            ]),
            // Maaşın bağlı olduğu düzenli gelir (ADR 0101).
            'salary_links' => $this->map(SalaryLink::where('user_id', $id), fn (SalaryLink $l) => ['recurring_rule_id' => $l->recurring_rule_id, 'previous_month' => $l->previous_month]),
            'stock_days' => $this->map(StockDay::where('user_id', $id), fn (StockDay $d) => [
                'kind' => $d->kind,
                'name' => $d->name,
                'on_date' => $d->on_date->toDateString(),
            ]),
            'subscription_details' => $this->map(SubscriptionDetail::where('user_id', $id), fn (SubscriptionDetail $d) => [
                'recurring_rule_id' => $d->recurring_rule_id,
                'usage' => $d->usage,
                'importance' => $d->importance,
                'trial_ends_on' => $d->trial_ends_on?->toDateString(),
                'alternative_amount_minor' => $d->alternative_minor,
                'alternative_period' => $d->alternative_period,
                'cancelled_on' => $d->cancelled_on?->toDateString(),
                'restarted_on' => $d->restarted_on?->toDateString(),
            ]),
            'financial_insights' => $this->map(FinancialInsight::where('user_id', $id), fn (FinancialInsight $i) => [
                'type' => $i->type->value,
                'period' => $i->period,
                'severity' => $i->severity,
                'amount' => $i->amount_minor === null ? null : Money::ofMinor($i->amount_minor, Currency::from($i->currency))->toDecimal(),
                'currency' => $i->currency,
                'status' => $i->status(),
                'created_at' => $this->time($i->created_at),
            ]),
            // Aylık finansal sağlık kayıtları (ADR 0061).
            'financial_health_snapshots' => $this->map(FinancialHealthSnapshot::where('user_id', $id), fn (FinancialHealthSnapshot $s) => [
                'month' => $s->month->format('Y-m'),
                'currency' => $s->currency,
                'version' => $s->version,
                'score' => $s->score,
                'coverage' => $s->coverage,
                'components' => $s->components,
            ]),
            'emergency_fund_settings' => $this->map(EmergencyFundSetting::where('user_id', $id), fn (EmergencyFundSetting $s) => [
                'currency' => $s->currency,
                'target_months' => $s->target_months,
                ...array_map(fn (?int $minor) => $minor === null ? null : Money::ofMinor($minor, Currency::from($s->currency))->toDecimal(), [
                    'monthly_expense' => $s->expense_minor, 'monthly_contribution' => $s->monthly_minor, 'other_savings' => $s->extra_minor,
                ]),
                'assets' => $s->assets ?? [],
                'goal_id' => $s->goal_id,
            ]),
            'planning_accounts' => $this->rows(
                DB::table('planning_accounts')->where('user_id', $id)->orderBy('id')->select(['account_id', 'purpose']),
                fn (object $a) => ['account_id' => (int) $a->account_id, 'purpose' => $a->purpose],
            ),
            // Projeler (ADR 0066); işlem projesini `project_id` ile taşır.
            'projects' => $this->map(Project::where('user_id', $id), fn (Project $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'kind' => $p->kind,
                'starts_on' => $p->starts_on?->toDateString(),
                'ends_on' => $p->ends_on?->toDateString(),
                'budget' => $p->budget_minor === null ? null : Money::ofMinor($p->budget_minor, Currency::from((string) $p->budget_currency))->toDecimal(),
                'budget_currency' => $p->budget_currency,
            ]),
            // Kategori → gider sınıfı seçimleri (ADR 0058).
            'category_expense_classes' => $this->rows(
                DB::table('category_expense_classes')->where('user_id', $id)->orderBy('id')->select(['category_id', 'expense_class']),
                fn (object $c) => [
                    'category_id' => (int) $c->category_id,
                    'category' => $this->categoryNames[$c->category_id] ?? null,
                    'expense_class' => $c->expense_class,
                ],
            ),
            // Kategori → TÜFE grubu seçimleri (ADR 0028).
            'category_cpi_groups' => $this->rows(
                DB::table('category_cpi_groups')->where('user_id', $id)->orderBy('id')->select(['category_id', 'cpi_group', 'updated_at']),
                fn (object $c) => [
                    'category_id' => (int) $c->category_id,
                    'category' => $this->categoryNames[$c->category_id] ?? null,
                    'cpi_group' => $c->cpi_group,
                ],
            ),
            'notifications' => $this->map(
                DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $id),
                fn (DatabaseNotification $n) => [
                    'id' => $n->id,
                    'type' => class_basename($n->type),
                    'data' => $n->data,
                    'read_at' => $this->time($n->read_at),
                    'created_at' => $this->time($n->created_at),
                ],
            ),
            // Açık oturumlar: cihaz ve IP kişisel veridir. Oturum içeriği (payload) yazılmaz.
            'sessions' => $this->rows(
                DB::table((string) config('session.table', 'sessions'))
                    ->where('user_id', $id)->orderBy('id')->select(['ip_address', 'user_agent', 'last_activity']),
                fn (object $s) => [
                    'ip_address' => $s->ip_address,
                    'user_agent' => $s->user_agent,
                    'last_activity' => $this->time(now()->setTimestamp((int) $s->last_activity)),
                ],
            ),
            // API belirteçleri: belirtecin özeti ve yetkileri yazılmaz.
            'api_tokens' => $this->map($user->tokens()->getQuery(), fn ($t) => [
                'name' => $t->name,
                'created_at' => $this->time($t->created_at),
                'last_used_at' => $this->time($t->last_used_at),
                'expires_at' => $this->time($t->expires_at),
            ]),
            'audit_log' => $this->map(AuditLog::where('user_id', $id), fn (AuditLog $a) => [
                'id' => $a->id,
                'action' => $a->action,
                'subject_type' => $a->subject_type,
                'subject_id' => $a->subject_id,
                'before' => $a->before,
                'after' => $a->after,
                'ip' => $a->ip,
                'request_id' => $a->request_id,
                'created_at' => $this->time($a->created_at),
            ]),
        ];
    }

    /** @return array<string, mixed> */
    private function profile(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'pending_email' => $user->pending_email,
            'email_verified_at' => $this->time($user->email_verified_at),
            'currency' => $user->currency,
            'locale' => $user->locale,
            'budget_start_day' => (int) $user->budget_start_day,
            'budget_start_shift' => $user->budget_start_shift,
            'payment_reminder_days' => $user->payment_reminder_days,
            'spending_alerts' => $user->spending_alerts,
            'recurring_suggestions' => $user->recurring_suggestions,
            'inflation_notifications' => $user->inflation_notifications,
            'muted_insights' => $user->muted_insights ?? [],
            'has_profile_photo' => $user->profile_photo !== null,
            'profile_photo' => $this->photo($user->profile_photo),
            'two_factor_enabled' => $user->hasTwoFactorEnabled(),
            'deletion_scheduled_at' => $this->time($user->deletion_scheduled_at),
            'created_at' => $this->time($user->created_at),
        ];
    }

    /** Fotoğraf dosyası data URI olarak (en çok 2 MB, yükleme sınırı); dosya yoksa null. */
    private function photo(?string $path): ?string
    {
        $disk = Storage::disk('public');
        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        $bytes = (string) $disk->get($path);
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
        if (! in_array($mime, ['image/jpeg', 'image/png'], true)) {
            return null;
        }

        return 'data:'.$mime.';base64,'.base64_encode($bytes);
    }

    /**
     * Sorgu oluşturucu satırlarını imleçle okur (modeli olmayan tablolar).
     *
     * @param  \Illuminate\Database\Query\Builder  $query
     * @param  callable(object): array<string, mixed>  $row
     * @return iterable<array<string, mixed>>
     */
    private function rows($query, callable $row): iterable
    {
        foreach ($query->cursor() as $record) {
            yield $row($record);
        }
    }

    /**
     * En kalabalık bölüm: satırlar modele çevrilmeden okunur (100 bin işlemde
     * sürenin çoğu model ve tarih nesnesi kurmaktı). Zamanlar UTC saklanır.
     *
     * @return iterable<array<string, mixed>>
     */
    private function transactionRows(int $userId): iterable
    {
        $chunks = DB::table('transactions')->where('user_id', $userId)
            ->select(['id', 'date', 'type', 'amount_minor', 'currency', 'account_id', 'category_id', 'expense_class', 'description', 'source', 'recurring_rule_id', 'installment_plan_id', 'installment_number', 'loan_id', 'term_deposit_id', 'zakat_payment_id', 'project_id', 'reverses_transaction_id', 'created_at'])
            ->lazyById(self::CHUNK)->chunk(self::CHUNK);
        foreach ($chunks as $chunk) {
            $splits = DB::table('transaction_splits')->whereIn('transaction_id', $chunk->pluck('id'))->orderBy('id')
                ->get(['transaction_id', 'category_id', 'amount_minor'])->groupBy('transaction_id');
            foreach ($chunk as $t) {
                yield [
                    'id' => (int) $t->id,
                    'date' => $t->date,
                    'type' => $t->type,
                    'amount' => $this->decimal((int) $t->amount_minor, $t->currency),
                    'currency' => $t->currency,
                    'account_id' => $t->account_id,
                    'account' => $this->accountNames[$t->account_id] ?? null,
                    'category_id' => $t->category_id,
                    'category' => $this->categoryNames[$t->category_id] ?? null,
                    'expense_class' => $t->expense_class,
                    'splits' => array_map(fn (object $s) => [
                        'category_id' => $s->category_id,
                        'category' => $this->categoryNames[$s->category_id] ?? null,
                        'amount' => $this->decimal((int) $s->amount_minor, $t->currency),
                        'currency' => $t->currency,
                    ], $splits->get($t->id)?->all() ?? []),
                    'description' => $t->description,
                    'source' => $t->source,
                    'recurring_rule_id' => $t->recurring_rule_id,
                    'installment_plan_id' => $t->installment_plan_id,
                    'installment_number' => $t->installment_number,
                    'loan_id' => $t->loan_id,
                    'term_deposit_id' => $t->term_deposit_id,
                    'zakat_payment_id' => $t->zakat_payment_id,
                    'project_id' => $t->project_id,
                    'reverses_transaction_id' => $t->reverses_transaction_id,
                    'created_at' => $t->created_at === null ? null : str_replace(' ', 'T', $t->created_at).'+00:00',
                ];
            }
        }
    }

    /** @return iterable<array<string, mixed>> */
    private function accountRows(int $userId): iterable
    {
        // Bakiye hesabı hesap başına değil, bütün hesaplar için üç toplu sorguyla yapılır.
        foreach ($this->accounts->listFor($userId, includeArchived: true)->loadMissing('cardCycles') as $a) {
            yield [
                'id' => $a->id,
                'name' => $a->name,
                'type' => $a->type,
                ...$this->money('opening_balance', $a->opening_balance),
                'balance' => $a->balance?->toDecimal(),
                'statement_day' => $a->statement_day,
                'payment_due_days' => $a->payment_due_days,
                'due_shift' => $a->due_shift->value,
                'card_cycles' => $a->cardCycles->map(fn (CardCycle $c) => [
                    'effective_from' => $this->date($c->effective_from),
                    'statement_day' => $c->statement_day,
                    'payment_due_days' => $c->payment_due_days,
                    'due_shift' => $c->due_shift->value,
                ])->all(),
                'credit_limit' => $a->credit_limit?->toDecimal(),
                'card_last_four' => $a->card_last_four,
                'archived_at' => $this->time($a->archived_at),
                'created_at' => $this->time($a->created_at),
            ];
        }
    }

    /**
     * Sorguyu kimlik sırasıyla parça parça okur ve her satırı dönüştürür.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @param  callable(TModel): array<string, mixed>  $row
     * @return iterable<array<string, mixed>>
     */
    private function map($query, callable $row): iterable
    {
        foreach ($query->lazyById(self::CHUNK) as $model) {
            yield $row($model);
        }
    }

    /**
     * @param  resource  $out
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function section($out, string $key, iterable $rows): int
    {
        fwrite($out, ",\n  ".$this->json($key).': [');
        $count = 0;
        foreach ($rows as $row) {
            fwrite($out, ($count > 0 ? ',' : '')."\n    ".$this->json($row));
            $count++;
        }
        fwrite($out, $count > 0 ? "\n  ]" : ']');

        return $count;
    }

    /** @return array<string, string|null> */
    private function money(string $key, ?Money $money): array
    {
        return [$key => $money?->toDecimal(), 'currency' => $money?->currency->value];
    }

    private function date(?DateTimeInterface $value): ?string
    {
        return $value?->format('Y-m-d');
    }

    private function time(?DateTimeInterface $value): ?string
    {
        return $value?->format(DATE_ATOM);
    }

    private function json(mixed $value): string
    {
        return json_encode($value, self::JSON_FLAGS);
    }
}
